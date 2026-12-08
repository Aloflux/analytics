<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Monitoring\UptimeMonitor;
use App\Services\Monitoring\UptimeStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SiteUptimeController extends Controller
{
    public function show(Site $site, UptimeStats $stats): View
    {
        $this->authorize('view', $site);

        return view('sites.uptime', [
            'site' => $site,
            'percentages' => [
                '24 hours' => $stats->uptimePercent($site, now()->subDay()),
                '7 days' => $stats->uptimePercent($site, now()->subDays(7)),
                '30 days' => $stats->uptimePercent($site, now()->subDays(30)),
                '90 days' => $stats->uptimePercent($site, now()->subDays(90)),
            ],
            'avgResponse' => $stats->averageResponse($site, now()->subDay()),
            'lastCheck' => $site->uptimeChecks()->latest('checked_at')->first(),
            'responseSeries' => $stats->responseSeries($site, now()->subDay()),
            'dailyBars' => $stats->dailyBars($site, 90),
            'incidents' => $site->uptimeIncidents()->latest('started_at')->limit(25)->get(),
            'openIncident' => $site->uptimeIncidents()->whereNull('resolved_at')->latest('started_at')->first(),
            'intervalMinutes' => (int) config('analytics.uptime.interval_minutes'),
            'slowThreshold' => (int) config('analytics.uptime.slow_threshold_ms'),
        ]);
    }

    public function check(Site $site, UptimeMonitor $monitor): RedirectResponse
    {
        $this->authorize('update', $site);

        $check = $monitor->check($site);

        return back()->with('status', $check->is_up
            ? "Up · HTTP {$check->status_code} in {$check->response_ms} ms."
            : "Down · {$check->error}");
    }
}
