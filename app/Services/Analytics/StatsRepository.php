<?php

namespace App\Services\Analytics;

use App\Models\Event;
use App\Models\Site;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Single read path for the dashboard and reports. For any requested
 * [from, to] range it merges:
 *
 *  - Pre-aggregated `daily_stats` / `stat_breakdowns` for days that have
 *    already been rolled up (cheap, indexed).
 *  - Raw `events` for every day that is not in those rollups — today
 *    (still accumulating) and any earlier day the nightly job missed —
 *    so a week / month filter never drops history.
 *
 * Segment filters (page, referrer, device, …) cannot be applied to the
 * rollups, so those queries read `events` for the whole range instead.
 */
class StatsRepository
{
    public function overview(Site $site, Carbon $from, Carbon $to, array $filters = []): array
    {
        if ($this->hasFilters($filters)) {
            return $this->eventOverview($site, $from, $to, $filters);
        }

        $rollup = $this->rollupOverview($site, $from, $to);
        $live = $this->overviewFromQuery($this->eventsWithoutRollups($site, $from, $to));

        return $this->combineOverviews($rollup, $live);
    }

    public function timeseries(Site $site, Carbon $from, Carbon $to, array $filters = []): array
    {
        if ($this->hasFilters($filters)) {
            $rows = $this->eventTimeseries($site, $from, $to, $filters);
        } else {
            $rows = $this->rollupTimeseries($site, $from, $to);

            foreach ($this->eventTimeseriesFromQuery($this->eventsWithoutRollups($site, $from, $to)) as $date => $visitors) {
                $rows[$date] = ($rows[$date] ?? 0) + $visitors;
            }
        }

        $series = [];
        for ($cursor = $from->copy(); $cursor->lte($to); $cursor->addDay()) {
            $series[$cursor->toDateString()] = $rows[$cursor->toDateString()] ?? 0;
        }

        return $series;
    }

    /** @return array<int, object{value: string, visitors: int, pageviews: int}> */
    public function breakdown(Site $site, string $dimension, Carbon $from, Carbon $to, int $limit = 10, array $filters = []): array
    {
        if ($this->hasFilters($filters)) {
            return collect($this->eventBreakdown($site, $dimension, $from, $to, $filters))
                ->sortByDesc('visitors')
                ->take($limit)
                ->values()
                ->all();
        }

        $historic = $this->rollupBreakdown($site, $dimension, $from, $to);

        foreach ($this->eventBreakdownFromQuery($this->eventsWithoutRollups($site, $from, $to), $dimension) as $row) {
            if ($historic->has($row->value)) {
                $historic[$row->value]->visitors += $row->visitors;
                $historic[$row->value]->pageviews += $row->pageviews;
            } else {
                $historic->put($row->value, $row);
            }
        }

        return $historic->sortByDesc('visitors')->take($limit)->values()->all();
    }

    public function paginatedEvents(Site $site, Carbon $from, Carbon $to, array $filters = [], int $perPage = 50): LengthAwarePaginator
    {
        return $this->eventModelQuery($site, $from, $to, $filters)
            ->orderByDesc('occurred_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function eventModelQuery(Site $site, Carbon $from, Carbon $to, array $filters = []): EloquentBuilder
    {
        $query = Event::query()
            ->where('site_id', $site->id)
            ->whereBetween('occurred_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);

        $this->applyFilters($query, $filters);

        return $query;
    }

    /** @return array<int, object{date: string, visitors: int, pageviews: int, sessions: int}> */
    public function dailyRows(Site $site, Carbon $from, Carbon $to, array $filters = []): array
    {
        if ($this->hasFilters($filters)) {
            $rows = $this->eventDailyRows($this->eventsInRange($site, $from, $to, $filters));
        } else {
            $rows = $this->rollupDailyRows($site, $from, $to);
            $rows = $rows->union($this->eventDailyRows($this->eventsWithoutRollups($site, $from, $to)));
        }

        $series = [];
        for ($cursor = $from->copy(); $cursor->lte($to); $cursor->addDay()) {
            $date = $cursor->toDateString();
            $row = $rows->get($date);

            $series[] = (object) [
                'date' => $date,
                'visitors' => (int) ($row->visitors ?? 0),
                'pageviews' => (int) ($row->pageviews ?? 0),
                'sessions' => (int) ($row->sessions ?? 0),
            ];
        }

        return $series;
    }

    public function realtimeVisitorCount(Site $site): int
    {
        return DB::table('events')
            ->where('site_id', $site->id)
            ->where('occurred_at', '>=', now()->subMinutes(5))
            ->distinct('visitor_hash')
            ->count('visitor_hash');
    }

    private function eventOverview(Site $site, Carbon $from, Carbon $to, array $filters = []): array
    {
        return $this->overviewFromQuery($this->eventsInRange($site, $from, $to, $filters));
    }

    private function overviewFromQuery(Builder $query): array
    {
        $row = (clone $query)
            ->selectRaw('count(distinct visitor_hash) as visitors, count(*) as pageviews, count(distinct session_id) as sessions, coalesce(sum(duration_seconds), 0) as total_duration_seconds')
            ->first();

        $bounces = (clone $query)
            ->select('session_id')
            ->groupBy('session_id')
            ->havingRaw('count(*) = 1')
            ->get()
            ->count();

        $sessions = (int) $row->sessions;
        $pageviews = (int) $row->pageviews;
        $duration = (int) $row->total_duration_seconds;

        return [
            'visitors' => (int) $row->visitors,
            'pageviews' => $pageviews,
            'sessions' => $sessions,
            'bounces' => $bounces,
            'bounce_rate' => $sessions > 0 ? round(($bounces / $sessions) * 100, 1) : 0.0,
            'avg_duration_seconds' => $pageviews > 0 ? (int) round($duration / $pageviews) : 0,
            'total_duration_seconds' => $duration,
        ];
    }

    /**
     * @param  array{visitors: int, pageviews: int, sessions: int, bounces: int, bounce_rate: float, avg_duration_seconds: int, total_duration_seconds: int}  $left
     * @param  array{visitors: int, pageviews: int, sessions: int, bounces: int, bounce_rate: float, avg_duration_seconds: int, total_duration_seconds: int}  $right
     * @return array{visitors: int, pageviews: int, sessions: int, bounce_rate: float, avg_duration_seconds: int}
     */
    private function combineOverviews(array $left, array $right): array
    {
        $sessions = $left['sessions'] + $right['sessions'];
        $bounces = $left['bounces'] + $right['bounces'];
        $pageviews = $left['pageviews'] + $right['pageviews'];
        $duration = $left['total_duration_seconds'] + $right['total_duration_seconds'];

        return [
            'visitors' => $left['visitors'] + $right['visitors'],
            'pageviews' => $pageviews,
            'sessions' => $sessions,
            'bounce_rate' => $sessions > 0 ? round(($bounces / $sessions) * 100, 1) : 0.0,
            'avg_duration_seconds' => $pageviews > 0 ? (int) round($duration / $pageviews) : 0,
        ];
    }

    /** @return array{visitors: int, pageviews: int, sessions: int, bounces: int, bounce_rate: float, avg_duration_seconds: int, total_duration_seconds: int} */
    private function rollupOverview(Site $site, Carbon $from, Carbon $to): array
    {
        $historicTo = $this->historicTo($from, $to);

        if ($historicTo === null) {
            return $this->emptyOverview();
        }

        $row = $this->historicRollupQuery($site, $from, $historicTo)
            ->selectRaw('coalesce(sum(visitors), 0) as visitors, coalesce(sum(pageviews), 0) as pageviews, coalesce(sum(sessions), 0) as sessions, coalesce(sum(bounces), 0) as bounces, coalesce(sum(total_duration_seconds), 0) as total_duration_seconds')
            ->first();

        return [
            'visitors' => (int) $row->visitors,
            'pageviews' => (int) $row->pageviews,
            'sessions' => (int) $row->sessions,
            'bounces' => (int) $row->bounces,
            'bounce_rate' => 0.0,
            'avg_duration_seconds' => 0,
            'total_duration_seconds' => (int) $row->total_duration_seconds,
        ];
    }

    /** @return array{visitors: int, pageviews: int, sessions: int, bounces: int, bounce_rate: float, avg_duration_seconds: int, total_duration_seconds: int} */
    private function emptyOverview(): array
    {
        return [
            'visitors' => 0,
            'pageviews' => 0,
            'sessions' => 0,
            'bounces' => 0,
            'bounce_rate' => 0.0,
            'avg_duration_seconds' => 0,
            'total_duration_seconds' => 0,
        ];
    }

    /** @return array<string, int> */
    private function eventTimeseries(Site $site, Carbon $from, Carbon $to, array $filters): array
    {
        return $this->eventTimeseriesFromQuery($this->eventsInRange($site, $from, $to, $filters));
    }

    /** @return array<string, int> */
    private function eventTimeseriesFromQuery(Builder $query): array
    {
        return $query
            ->selectRaw('date(occurred_at) as date, count(distinct visitor_hash) as visitors')
            ->groupBy(DB::raw('date(occurred_at)'))
            ->pluck('visitors', 'date')
            ->mapWithKeys(fn ($visitors, $date) => [Carbon::parse($date)->toDateString() => (int) $visitors])
            ->all();
    }

    /** @return array<string, int> */
    private function rollupTimeseries(Site $site, Carbon $from, Carbon $to): array
    {
        $historicTo = $this->historicTo($from, $to);

        if ($historicTo === null) {
            return [];
        }

        return $this->historicRollupQuery($site, $from, $historicTo)
            ->orderBy('date')
            ->pluck('visitors', 'date')
            ->mapWithKeys(fn ($visitors, $date) => [Carbon::parse($date)->toDateString() => (int) $visitors])
            ->all();
    }

    /** @return array<int, object{value: string, visitors: int, pageviews: int}> */
    private function eventBreakdown(Site $site, string $dimension, Carbon $from, Carbon $to, array $filters = []): array
    {
        return $this->eventBreakdownFromQuery($this->eventsInRange($site, $from, $to, $filters), $dimension);
    }

    /** @return array<int, object{value: string, visitors: int, pageviews: int}> */
    private function eventBreakdownFromQuery(Builder $query, string $dimension): array
    {
        $column = match ($dimension) {
            'page' => 'pathname',
            'hostname' => 'hostname',
            'referrer' => 'referrer_domain',
            'country' => 'country_code',
            'device' => 'device_type',
            'browser' => 'browser',
            'os' => 'os',
            'utm_source', 'utm_medium', 'utm_campaign' => $dimension,
            default => throw new \InvalidArgumentException("Unknown dimension [{$dimension}]"),
        };

        $valueExpression = $dimension === 'referrer' ? "coalesce({$column}, 'Direct')" : $column;

        if ($dimension !== 'referrer') {
            $query->whereNotNull($column);
        }

        return $query
            ->selectRaw("{$valueExpression} as value, count(distinct visitor_hash) as visitors, count(*) as pageviews")
            ->groupBy(DB::raw($valueExpression))
            ->get()
            ->all();
    }

    /** @return \Illuminate\Support\Collection<string, object{value: string, visitors: int, pageviews: int}> */
    private function rollupBreakdown(Site $site, string $dimension, Carbon $from, Carbon $to)
    {
        $historicTo = $this->historicTo($from, $to);

        if ($historicTo === null) {
            return collect();
        }

        return DB::table('stat_breakdowns')
            ->where('site_id', $site->id)
            ->where('dimension', $dimension)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $historicTo->toDateString())
            ->selectRaw('value, sum(visitors) as visitors, sum(pageviews) as pageviews')
            ->groupBy('value')
            ->get()
            ->keyBy('value');
    }

    /** @return \Illuminate\Support\Collection<string, object{date: string, visitors: int, pageviews: int, sessions: int}> */
    private function eventDailyRows(Builder $query)
    {
        return $query
            ->selectRaw('date(occurred_at) as date, count(distinct visitor_hash) as visitors, count(*) as pageviews, count(distinct session_id) as sessions')
            ->groupBy(DB::raw('date(occurred_at)'))
            ->orderBy('date')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->date)->toDateString());
    }

    /** @return \Illuminate\Support\Collection<string, object{date: string, visitors: int, pageviews: int, sessions: int}> */
    private function rollupDailyRows(Site $site, Carbon $from, Carbon $to)
    {
        $historicTo = $this->historicTo($from, $to);

        if ($historicTo === null) {
            return collect();
        }

        return $this->historicRollupQuery($site, $from, $historicTo)
            ->select('date', 'visitors', 'pageviews', 'sessions')
            ->orderBy('date')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->date)->toDateString());
    }

    /**
     * Raw pageview rows in the range with the dashboard's traffic filters
     * applied. Used by GoalStats to scope conversions to the same segment.
     */
    public function filteredEvents(Site $site, Carbon $from, Carbon $to, array $filters = []): Builder
    {
        return $this->eventsInRange($site, $from, $to, $filters);
    }

    private function eventsInRange(Site $site, Carbon $from, Carbon $to, array $filters = []): Builder
    {
        $query = DB::table('events')
            ->where('site_id', $site->id)
            ->whereBetween('occurred_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);

        $this->applyFilters($query, $filters);

        return $query;
    }

    /**
     * Hits in the range whose calendar day has not been written to daily_stats.
     * Covers today (still accumulating) and any earlier day the rollup missed.
     */
    private function eventsWithoutRollups(Site $site, Carbon $from, Carbon $to, array $filters = []): Builder
    {
        return $this->eventsInRange($site, $from, $to, $filters)
            ->whereNotExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('daily_stats')
                    ->whereColumn('daily_stats.site_id', 'events.site_id')
                    ->whereRaw('date(daily_stats.date) = date(events.occurred_at)');
            });
    }

    private function applyFilters(Builder|EloquentBuilder $query, array $filters): void
    {
        foreach ($filters as $key => $value) {
            match ($key) {
                'path' => $query->where('pathname', $value),
                'hostname' => $query->where('hostname', $value),
                'referrer' => $value === 'Direct'
                    ? $query->whereNull('referrer_domain')
                    : $query->where('referrer_domain', $value),
                'device' => $query->where('device_type', $value),
                'country' => $query->where('country_code', $value),
                'browser' => $query->where('browser', $value),
                'utm_source' => $query->where('utm_source', $value),
                default => null,
            };
        }
    }

    private function hasFilters(array $filters): bool
    {
        return $filters !== [];
    }

    private function historicRollupQuery(Site $site, Carbon $from, Carbon $historicTo): Builder
    {
        return DB::table('daily_stats')
            ->where('site_id', $site->id)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $historicTo->toDateString());
    }

    private function historicTo(Carbon $from, Carbon $to): ?Carbon
    {
        $end = $to->lt($this->yesterday()) ? $to->copy() : $this->yesterday();

        return $from->lte($end) ? $end : null;
    }

    private function yesterday(): Carbon
    {
        return today()->subDay();
    }
}
