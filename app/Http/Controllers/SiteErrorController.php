<?php

namespace App\Http\Controllers;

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
 * JavaScript errors captured by tracker.js, grouped into issues.
 */
class SiteErrorController extends Controller
{
    public function index(Request $request, Site $site): View
    {
        $this->authorize('view', $site);

        $window = ReportWindow::fromRequest($request, $site);
        [$start, $end] = [$window->from->copy()->startOfDay(), $window->to->copy()->endOfDay()];
        $status = in_array($request->query('status'), [...ErrorGroup::STATUSES, 'all'], true) ? $request->query('status') : ErrorGroup::UNRESOLVED;

        $events = fn () => $site->errorEvents()->whereBetween('occurred_at', [$start, $end]);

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
        $sessions = (int) $site->events()->whereBetween('occurred_at', [$start, $end])->distinct()->count('session_id');

        return view('sites.errors.index', [
            'site' => $site,
            'window' => $window,
            'range' => $window->range,
            'rangeLabel' => $window->label(),
            'from' => $window->from,
            'to' => $window->to,
            'earliest' => $window->earliest,
            'filterUrl' => fn (array $overrides = []) => $window->url('sites.errors', $site, ['status' => $status, ...$overrides]),
            'status' => $status,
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

        return view('sites.errors.show', [
            'site' => $site,
            'error' => $error,
            'range' => $window->range,
            'rangeLabel' => $window->label(),
            'from' => $window->from,
            'to' => $window->to,
            'earliest' => $window->earliest,
            'filterUrl' => fn (array $overrides = []) => $window->url('sites.errors.show', $site, ['error' => $error->id, ...$overrides]),
            'backUrl' => $window->url('sites.errors', $site),
            'latest' => $error->events()->latest('occurred_at')->first(),
            'recent' => $error->events()->latest('occurred_at')->limit(20)->get(),
            'hits' => $events()->count(),
            'affected' => $events()->distinct()->count('visitor_hash'),
            'timeseries' => $this->daily($events(), $window->from, $window->to),
            'topPages' => $breakdown('pathname'),
            'topBrowsers' => $breakdown('browser'),
            'topOs' => $breakdown('os'),
        ]);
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
