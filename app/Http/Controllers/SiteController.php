<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Analytics\GoalStats;
use App\Services\Analytics\ReportWindow;
use App\Services\Analytics\StatsRepository;
use App\Services\Analytics\VitalsStats;
use App\Services\Monitoring\UptimeStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function index(Request $request): View
    {
        $sites = $request->user()->accessibleSites()
            ->with(['members', 'user'])
            ->withCount(['events as pageviews_today' => fn ($query) => $query->whereDate('occurred_at', today())])
            ->latest()
            ->get();

        return view('sites.index', compact('sites'));
    }

    public function create(): View
    {
        return view('sites.create');
    }

    public function store(Request $request): RedirectResponse
    {
        // Normalise first so "https://Blog.Example.com/" is accepted and the
        // unique check runs against the value that is actually stored.
        $request->merge(['domain' => Site::normalizeDomain($request->input('domain'))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'domain' => [
                'required', 'string', 'max:255', 'unique:sites,domain',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/',
            ],
            'timezone' => ['required', 'string', 'timezone'],
        ], [
            'domain.regex' => 'Enter a domain or subdomain such as example.com or blog.example.com.',
            'domain.unique' => 'This domain is already being tracked.',
        ]);

        $validated += $this->subdomainSettings($request, $validated['domain']);

        $site = $request->user()->sites()->create($validated);

        return redirect()->route('sites.show', $site)->with('status', 'Site added. Install the tracking snippet to start collecting data.');
    }

    public function show(Request $request, Site $site, StatsRepository $stats, GoalStats $goalStats, UptimeStats $uptimeStats, VitalsStats $vitals): View
    {
        $this->authorize('view', $site);

        $window = ReportWindow::fromRequest($request, $site);
        $from = $window->from;
        $to = $window->to;
        $range = $window->range;
        $filters = $window->filters;
        $filterUrl = $window->filterUrl('sites.show', $site);

        $overview = $stats->overview($site, $from, $to, $filters);

        return view('sites.show', [
            'site' => $site,
            'range' => $range,
            'rangeLabel' => $window->label(),
            'from' => $from,
            'to' => $to,
            'earliest' => $window->earliest,
            'filters' => $filters,
            'filterUrl' => $filterUrl,
            'exportUrl' => $window->url('sites.export', $site),
            'overview' => $overview,
            'goalConversions' => $goalStats->conversions($site, $from, $to, $filters, (int) $overview['visitors']),
            'topEvents' => $goalStats->topEvents($site, $from, $to, $filters),
            'timeseries' => $stats->timeseries($site, $from, $to, $filters),
            'topPages' => $stats->breakdown($site, 'page', $from, $to, filters: $filters),
            'topReferrers' => $stats->breakdown($site, 'referrer', $from, $to, filters: $filters),
            'topCountries' => $stats->breakdown($site, 'country', $from, $to, filters: $filters),
            'topDevices' => $stats->breakdown($site, 'device', $from, $to, filters: $filters),
            'topBrowsers' => $stats->breakdown($site, 'browser', $from, $to, filters: $filters),
            'topHostnames' => $site->includesSubdomains()
                ? $stats->breakdown($site, 'hostname', $from, $to, filters: $filters)
                : [],
            'filterOptions' => [
                'path' => $stats->breakdown($site, 'page', $from, $to, 25),
                'referrer' => $stats->breakdown($site, 'referrer', $from, $to, 25),
                'device' => $stats->breakdown($site, 'device', $from, $to, 25),
                'country' => $stats->breakdown($site, 'country', $from, $to, 25),
                'browser' => $stats->breakdown($site, 'browser', $from, $to, 25),
                'utm_source' => $stats->breakdown($site, 'utm_source', $from, $to, 25),
                ...($site->includesSubdomains()
                    ? ['hostname' => $stats->breakdown($site, 'hostname', $from, $to, 25)]
                    : []),
            ],
            'realtimeVisitors' => $stats->realtimeVisitorCount($site),
            'health' => [
                'errors' => $site->errorEvents()->whereBetween('occurred_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->count(),
                'unresolved' => $site->errorGroups()->where('status', 'unresolved')->count(),
                'uptime' => $uptimeStats->uptimePercent($site, now()->subDays(30)),
                'response' => $uptimeStats->averageResponse($site, now()->subDay()),
                'lcp' => $vitals->p75($vitals->query($site, $from, $to)->where('metric', 'LCP')),
            ],
        ]);
    }

    public function edit(Site $site): View
    {
        $this->authorize('update', $site);

        return view('sites.edit', [
            'site' => $site,
            'goals' => $site->goals()->orderBy('name')->get(),
            'knownSubdomains' => $site->knownSubdomains(),
            'parentSites' => $site->parentSitesCountingThis(),
            'recentEventNames' => $site->customEvents()
                ->where('occurred_at', '>=', now()->subDays(30))
                ->distinct()
                ->orderBy('name')
                ->limit(50)
                ->pluck('name'),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'string', 'timezone'],
        ]);

        $validated += $this->subdomainSettings($request, $site->domain);
        $validated += $this->monitoringSettings($request, $site);

        $site->update($validated);

        return redirect()->route('sites.show', $site)->with('status', 'Site updated.');
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->authorize('delete', $site);

        $site->delete();

        return redirect()->route('sites.index')->with('status', 'Site removed.');
    }

    /**
     * Error tracking / uptime toggles and the uptime URL. Only applied when
     * the settings form sent them, so other callers keep current values.
     * The uptime URL must stay on this site's domain (or a subdomain), so
     * the checker can't be pointed at arbitrary hosts.
     *
     * @return array<string, mixed>
     */
    private function monitoringSettings(Request $request, Site $site): array
    {
        if (! $request->has('monitoring')) {
            return [];
        }

        $request->validate([
            'uptime_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'uptime_paths' => ['nullable', 'string', 'max:10000'],
        ]);

        $url = trim((string) $request->input('uptime_url')) ?: null;

        if ($url !== null) {
            $host = Site::normalizeDomain(parse_url($url, PHP_URL_HOST) ?: '');

            if ($host !== $site->domain && ! str_ends_with($host, '.'.$site->domain)) {
                throw ValidationException::withMessages([
                    'uptime_url' => 'The URL must be on '.$site->domain.' or one of its subdomains.',
                ]);
            }
        }

        return [
            'error_tracking_enabled' => $request->boolean('error_tracking_enabled'),
            'uptime_enabled' => $request->boolean('uptime_enabled'),
            'uptime_alerts_enabled' => $request->boolean('uptime_alerts_enabled'),
            'uptime_url' => $url,
            'uptime_paths' => $this->uptimePaths((string) $request->input('uptime_paths'), $site, $url),
        ];
    }

    /**
     * Extra pages to monitor, one per line: a path ("/checkout") is put on
     * the main uptime URL's origin, a full URL must be on this site's
     * domain. At most 10.
     *
     * @return list<string>|null
     */
    private function uptimePaths(string $input, Site $site, ?string $mainUrl): ?array
    {
        $main = parse_url($mainUrl ?? 'https://'.$site->domain);
        $origin = ($main['scheme'] ?? 'https').'://'.($main['host'] ?? $site->domain).(isset($main['port']) ? ':'.$main['port'] : '');
        $urls = [];

        foreach (preg_split('/[\r\n,]+/', $input) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $url = str_starts_with($line, '/') ? $origin.$line : $line;
            $host = Site::normalizeDomain((string) parse_url($url, PHP_URL_HOST));

            if (filter_var($url, FILTER_VALIDATE_URL) === false
                || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
                || mb_strlen($url) > 2048) {
                throw ValidationException::withMessages(['uptime_paths' => "\"{$line}\" isn’t a valid path or URL."]);
            }

            if ($host !== $site->domain && ! str_ends_with($host, '.'.$site->domain)) {
                throw ValidationException::withMessages(['uptime_paths' => "\"{$line}\" must be on {$site->domain} or one of its subdomains."]);
            }

            $urls[] = $url;
        }

        $urls = array_values(array_unique($urls));

        if (count($urls) > 10) {
            throw ValidationException::withMessages(['uptime_paths' => 'Monitor at most 10 extra pages.']);
        }

        return $urls === [] ? null : $urls;
    }

    /**
     * Subdomain mode plus the hosts picked for "selected". Hosts come from
     * the checkbox list (included_subdomains[]) and a free-text field
     * (included_subdomains_extra: "blog, shop.example.com"); a bare label
     * like "blog" is expanded to blog.<domain>.
     *
     * @return array{subdomain_mode: string, included_subdomains: array<int, string>|null}
     */
    private function subdomainSettings(Request $request, string $domain): array
    {
        $request->validate([
            'subdomain_mode' => ['nullable', Rule::in([Site::SUBDOMAINS_NONE, Site::SUBDOMAINS_ALL, Site::SUBDOMAINS_SELECTED])],
            'included_subdomains' => ['nullable', 'array', 'max:100'],
            'included_subdomains.*' => ['string', 'max:255'],
            'included_subdomains_extra' => ['nullable', 'string', 'max:2000'],
        ]);

        $mode = $request->input('subdomain_mode') ?: Site::SUBDOMAINS_NONE;

        if ($mode !== Site::SUBDOMAINS_SELECTED) {
            return ['subdomain_mode' => $mode, 'included_subdomains' => null];
        }

        $raw = array_merge(
            (array) $request->input('included_subdomains', []),
            preg_split('/[\s,]+/', (string) $request->input('included_subdomains_extra'), -1, PREG_SPLIT_NO_EMPTY),
        );

        $hosts = [];
        $invalid = [];

        foreach ($raw as $value) {
            $host = Site::normalizeDomain($value);

            if ($host !== '' && ! str_contains($host, '.')) {
                $host .= '.'.$domain;
            }

            if ($host === '') {
                continue;
            }

            if (! str_ends_with($host, '.'.$domain) || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $host)) {
                $invalid[] = $value;

                continue;
            }

            $hosts[$host] = $host;
        }

        if ($invalid !== []) {
            throw ValidationException::withMessages([
                'included_subdomains' => 'Not a subdomain of '.$domain.': '.implode(', ', $invalid).'.',
            ]);
        }

        if ($hosts === []) {
            throw ValidationException::withMessages([
                'included_subdomains' => 'Pick at least one subdomain, or choose "All subdomains".',
            ]);
        }

        sort($hosts);

        return ['subdomain_mode' => $mode, 'included_subdomains' => array_values($hosts)];
    }
}
