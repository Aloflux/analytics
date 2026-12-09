<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\WebVital;
use App\Services\Analytics\ReportWindow;
use App\Services\Analytics\VitalsStats;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Real-user page speed (Core Web Vitals) measured by tracker.js.
 */
class SiteVitalsController extends Controller
{
    public function show(Request $request, Site $site, VitalsStats $stats): View
    {
        $this->authorize('view', $site);

        $window = ReportWindow::fromRequest($request, $site);
        $metric = isset(WebVital::METRICS[$request->query('metric')]) ? $request->query('metric') : 'LCP';
        $filters = [
            'device' => in_array($request->query('device'), ['desktop', 'mobile', 'tablet'], true) ? $request->query('device') : null,
            'path' => is_string($request->query('page')) && $request->query('page') !== '' ? $request->query('page') : null,
            'release' => is_string($request->query('release')) && $request->query('release') !== '' ? $request->query('release') : null,
        ];
        $base = $stats->query($site, $window->from, $window->to, $filters);
        $params = ['metric' => $metric, 'device' => $filters['device'], 'page' => $filters['path'], 'release' => $filters['release']];

        return view('sites.vitals', [
            'site' => $site,
            'range' => $window->range,
            'rangeLabel' => $window->label(),
            'from' => $window->from,
            'to' => $window->to,
            'earliest' => $window->earliest,
            'filterUrl' => fn (array $overrides = []) => $window->url('sites.vitals', $site, [...$params, ...$overrides]),
            'metric' => $metric,
            'filters' => $filters,
            'summary' => $stats->summary($base),
            'daily' => $stats->daily($base, $metric, $window->from, $window->to),
            'pages' => $filters['path'] ? [] : $stats->breakdown($base, 'pathname'),
            'releases' => $filters['release'] ? [] : $stats->breakdown($base, 'release', 5),
        ]);
    }
}
