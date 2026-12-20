<?php

namespace App\Http\Controllers;

use App\Models\ErrorEvent;
use App\Models\ErrorGroup;
use App\Models\Site;
use App\Services\Analytics\ReportWindow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Errors grouped into issues: JavaScript errors captured by tracker.js and
 * server-side exceptions reported by the site's backend.
 */
class SiteErrorController extends Controller
{
    public function index(Request $request, Site $site): View
    {
        $this->authorize('view', $site);

        $window = ReportWindow::fromRequest($request, $site);
        [$start, $end] = [$window->from->copy()->startOfDay(), $window->to->copy()->endOfDay()];
        $status = in_array($request->query('status'), [...ErrorGroup::STATUSES, 'all'], true) ? $request->query('status') : ErrorGroup::UNRESOLVED;
        $release = is_string($request->query('release')) && $request->query('release') !== '' ? mb_substr($request->query('release'), 0, 64) : null;

        $events = fn () => $site->errorEvents()->whereBetween('occurred_at', [$start, $end])
            ->when($release, fn ($q) => $q->where('release', $release));

        $inRange = $events()
            ->select('error_group_id', DB::raw('count(*) as hits'), DB::raw('count(distinct visitor_hash) as visitors'))
            ->groupBy('error_group_id')
            ->get()
            ->keyBy('error_group_id');

        $groups = $site->errorGroups()
            ->when($status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->whereIn('id', $inRange->keys())
            ->orderByDesc('last_seen_at')
            ->get()
            ->each(function (ErrorGroup $group) use ($inRange) {
                $group->hits = (int) $inRange[$group->id]->hits;
                $group->affected = (int) $inRange[$group->id]->visitors;
            })
            ->sortByDesc('hits')
            ->values();

        $statusCounts = $site->errorGroups()
            ->whereIn('id', $inRange->keys())
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $errorSessions = (int) $events()->whereNotNull('session_id')->distinct()->count('session_id');
        $sessions = (int) $site->events()->whereBetween('occurred_at', [$start, $end])
            ->when($release, fn ($q) => $q->where('release', $release))
            ->distinct()->count('session_id');

        return view('sites.errors.index', [
            'site' => $site,
            'window' => $window,
            'range' => $window->range,
            'rangeLabel' => $window->label(),
            'from' => $window->from,
            'to' => $window->to,
            'earliest' => $window->earliest,
            'filterUrl' => fn (array $overrides = []) => $window->url('sites.errors', $site, ['status' => $status, 'release' => $release, ...$overrides]),
            'status' => $status,
            'release' => $release,
            'releases' => $release ? collect() : $this->releaseHealth($site, $start, $end),
            'statusCounts' => $statusCounts,
            'groups' => $groups,
            'totals' => [
                'errors' => (int) $inRange->sum('hits'),
                'issues' => $inRange->count(),
                'affected' => (int) $events()->distinct()->count('visitor_hash'),
                'crash_free' => $sessions > 0 ? round(max(0, 1 - $errorSessions / $sessions) * 100, 1) : null,
            ],
            'timeseries' => $this->daily($events(), $window->from, $window->to),
        ]);
    }

    public function show(Request $request, Site $site, ErrorGroup $error): View
    {
        $this->authorize('view', $site);
        abort_unless($error->site_id === $site->id, 404);

        $window = ReportWindow::fromRequest($request, $site);
        [$start, $end] = [$window->from->copy()->startOfDay(), $window->to->copy()->endOfDay()];
        $events = fn () => $error->events()->whereBetween('occurred_at', [$start, $end]);

        $breakdown = fn (string $column) => $events()
            ->select($column.' as value', DB::raw('count(*) as visitors'))
            ->groupBy($column)
            ->orderByDesc('visitors')
            ->limit(6)
            ->get()
            ->all();

        $latest = $error->events()->latest('occurred_at')->first();

        return view('sites.errors.show', [
            'site' => $site,
            'error' => $error,
            'copyText' => $this->copyText($site, $error, $latest),
            'range' => $window->range,
            'rangeLabel' => $window->label(),
            'from' => $window->from,
            'to' => $window->to,
            'earliest' => $window->earliest,
            'filterUrl' => fn (array $overrides = []) => $window->url('sites.errors.show', $site, ['error' => $error->id, ...$overrides]),
            'backUrl' => $window->url('sites.errors', $site),
            'latest' => $latest,
            'recent' => $error->events()->latest('occurred_at')->limit(20)->get(),
            'hits' => $events()->count(),
            'affected' => $events()->distinct()->count('visitor_hash'),
            'timeseries' => $this->daily($events(), $window->from, $window->to),
            'topPages' => $breakdown('pathname'),
            'topBrowsers' => $breakdown('browser'),
            'topOs' => $breakdown('os'),
            'topEnvironments' => $error->isServer() ? array_values(array_filter($breakdown('environment'), fn ($row) => $row->value !== null)) : [],
            'topReleases' => $events()->whereNotNull('release')
                ->select('release as value', DB::raw('count(*) as visitors'))
                ->groupBy('release')
                ->orderByDesc('visitors')
                ->limit(6)
                ->get()
                ->all(),
            'latestWithCrumbs' => $error->events()->whereNotNull('breadcrumbs')->latest('occurred_at')->first(),
        ]);
    }

    /**
     * The issue as plain text, for "Copy error": what it is, where it
     * happened (from the latest event), the stack trace and, for browser
     * errors, the breadcrumbs. Ready to paste into a ticket, chat or an AI
     * assistant.
     */
    private function copyText(Site $site, ErrorGroup $error, ?ErrorEvent $latest): string
    {
        $tz = $site->timezone;
        $where = $error->source
            ? $error->source.($error->isServer() && $latest?->line ? ':'.$latest->line : ($latest?->line ? ':'.$latest->line.($latest->column ? ':'.$latest->column : '') : ''))
            : null;

        $details = array_filter([
            'Site' => $site->domain,
            'Origin' => $error->isServer() ? 'Server' : 'Browser',
            'File' => $where,
            $error->isServer() ? 'Request' : 'Page' => $latest ? trim(($latest->request_method ?? '').' '.$latest->hostname.$latest->pathname) : null,
            'Environment' => $latest?->environment,
            'Browser' => $latest && $latest->browser ? trim($latest->browser.($latest->os ? ' on '.$latest->os : '')) : null,
            'Release' => $latest?->release,
            'Status' => ucfirst($error->status),
            'Occurrences' => (string) $error->occurrences,
            'First seen' => $error->first_seen_at?->timezone($tz)->format('Y-m-d H:i:s T'),
            'Last seen' => ($latest?->occurred_at ?? $error->last_seen_at)?->timezone($tz)->format('Y-m-d H:i:s T'),
            'Link' => route('sites.errors.show', [$site, $error]),
        ], fn ($value) => $value !== null && $value !== '');

        $width = max(array_map('mb_strlen', array_keys($details))) + 1;
        $lines = [$error->type.': '.$error->message, ''];

        foreach ($details as $label => $value) {
            $lines[] = str_pad($label.':', $width + 1).$value;
        }

        if ($latest?->stack) {
            array_push($lines, '', 'Stack trace:', $latest->stack);
        }

        $crumbs = $latest?->breadcrumbs ?? [];
        if (! $error->isServer() && $crumbs !== []) {
            $end = collect($crumbs)->max('t') ?: 0;
            array_push($lines, '', 'Breadcrumbs (oldest first):');
            foreach ($crumbs as $crumb) {
                $lines[] = sprintf('  %6.1fs  %-10s %s', ($crumb['t'] - $end) / 1000, $crumb['c'], $crumb['m']);
            }
        }

        return implode("\n", $lines)."\n";
    }

    public function update(Request $request, Site $site, ErrorGroup $error): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($error->site_id === $site->id, 404);

        $status = $request->validate(['status' => ['required', Rule::in(ErrorGroup::STATUSES)]])['status'];

        $error->update([
            'status' => $status,
            'resolved_at' => $status === ErrorGroup::RESOLVED ? now() : null,
        ]);

        return back()->with('status', match ($status) {
            ErrorGroup::RESOLVED => 'Issue resolved. It will reopen if the error happens again.',
            ErrorGroup::IGNORED => 'Issue ignored.',
            default => 'Issue reopened.',
        });
    }

    /**
     * Crash-free sessions, error counts and new issues for the most recent
     * releases (set with data-release on the snippet) seen in the range.
     *
     * @return \Illuminate\Support\Collection<int, array{release: string, sessions: int, error_sessions: int, crash_free: ?float, errors: int, new_issues: int, latest: Carbon}>
     */
    private function releaseHealth(Site $site, Carbon $start, Carbon $end)
    {
        $rows = $site->events()->whereBetween('occurred_at', [$start, $end])->whereNotNull('release')
            ->select('release', DB::raw('count(distinct session_id) as sessions'), DB::raw('max(occurred_at) as latest'))
            ->groupBy('release')
            ->orderByDesc('latest')
            ->limit(8)
            ->get();

        if ($rows->isEmpty()) {
            return collect();
        }

        $names = $rows->pluck('release');
        $errors = $site->errorEvents()->whereBetween('occurred_at', [$start, $end])->whereIn('release', $names)
            ->select('release', DB::raw('count(*) as errors'), DB::raw('count(distinct session_id) as error_sessions'))
            ->groupBy('release')
            ->get()
            ->keyBy('release');
        $newIssues = $site->errorGroups()->whereIn('first_release', $names)
            ->select('first_release', DB::raw('count(*) as total'))
            ->groupBy('first_release')
            ->pluck('total', 'first_release');

        return $rows->map(function ($row) use ($errors, $newIssues) {
            $sessions = (int) $row->sessions;
            $errorSessions = (int) ($errors[$row->release]->error_sessions ?? 0);

            return [
                'release' => $row->release,
                'sessions' => $sessions,
                'error_sessions' => $errorSessions,
                'crash_free' => $sessions > 0 ? round(max(0, 1 - $errorSessions / $sessions) * 100, 1) : null,
                'errors' => (int) ($errors[$row->release]->errors ?? 0),
                'new_issues' => (int) ($newIssues[$row->release] ?? 0),
                'latest' => Carbon::parse($row->latest),
            ];
        });
    }

    /** @return array<string, int> */
    private function daily($query, Carbon $from, Carbon $to): array
    {
        $rows = $query
            ->selectRaw('date(occurred_at) as day, count(*) as total')
            ->groupBy(DB::raw('date(occurred_at)'))
            ->pluck('total', 'day')
            ->mapWithKeys(fn ($total, $day) => [Carbon::parse($day)->toDateString() => (int) $total]);

        $series = [];
        for ($cursor = $from->copy(); $cursor->lte($to); $cursor->addDay()) {
            $series[$cursor->toDateString()] = $rows[$cursor->toDateString()] ?? 0;
        }

        return $series;
    }
}
