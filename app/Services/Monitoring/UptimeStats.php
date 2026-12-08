<?php

namespace App\Services\Monitoring;

use App\Models\Site;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class UptimeStats
{
    /** Percentage of successful checks since $since, or null with no checks. */
    public function uptimePercent(Site $site, Carbon $since): ?float
    {
        $row = $site->uptimeChecks()
            ->where('checked_at', '>=', $since)
            ->selectRaw('count(*) as total, sum(case when is_up then 1 else 0 end) as up')
            ->first();

        return $row && $row->total > 0 ? round($row->up / $row->total * 100, 2) : null;
    }

    public function averageResponse(Site $site, Carbon $since): ?int
    {
        $avg = $site->uptimeChecks()->where('checked_at', '>=', $since)->where('is_up', true)->avg('response_ms');

        return $avg !== null ? (int) round($avg) : null;
    }

    /**
     * Every check since $since, oldest first, for the response-time chart.
     *
     * @return list<array{t: string, ms: ?int, up: bool}>
     */
    public function responseSeries(Site $site, Carbon $since): array
    {
        return $site->uptimeChecks()
            ->where('checked_at', '>=', $since)
            ->orderBy('checked_at')
            ->get(['checked_at', 'response_ms', 'is_up'])
            ->map(fn ($check) => [
                't' => $check->checked_at->toIso8601String(),
                'ms' => $check->is_up ? $check->response_ms : null,
                'up' => $check->is_up,
            ])
            ->all();
    }

    /**
     * One entry per day for the last $days days: uptime % (null when the
     * day has no checks) and how many failed checks there were.
     *
     * @return list<array{date: string, percent: ?float, failed: int}>
     */
    public function dailyBars(Site $site, int $days): array
    {
        $since = Carbon::today()->subDays($days - 1);

        $rows = $site->uptimeChecks()
            ->where('checked_at', '>=', $since)
            ->selectRaw('date(checked_at) as day, count(*) as total, sum(case when is_up then 1 else 0 end) as up')
            ->groupBy(DB::raw('date(checked_at)'))
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->day)->toDateString());

        $bars = [];
        for ($cursor = $since->copy(); $cursor->lte(Carbon::today()); $cursor->addDay()) {
            $row = $rows[$cursor->toDateString()] ?? null;
            $bars[] = [
                'date' => $cursor->toDateString(),
                'percent' => $row && $row->total > 0 ? round($row->up / $row->total * 100, 2) : null,
                'failed' => $row ? (int) $row->total - (int) $row->up : 0,
            ];
        }

        return $bars;
    }
}
