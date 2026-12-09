<?php

namespace App\Services\Analytics;

use App\Models\Site;
use App\Models\WebVital;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Web Vitals reporting. Every figure is the 75th percentile (p75), the
 * value Google uses to judge a page: 75% of page loads were at least
 * this fast.
 */
class VitalsStats
{
    /** @param  array{device?: ?string, path?: ?string, release?: ?string}  $filters */
    public function query(Site $site, Carbon $from, Carbon $to, array $filters = []): Builder
    {
        return $site->webVitals()->getQuery()
            ->whereBetween('occurred_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($filters['device'] ?? null, fn (Builder $q, $device) => $q->where('device_type', $device))
            ->when($filters['path'] ?? null, fn (Builder $q, $path) => $q->where('pathname', $path))
            ->when($filters['release'] ?? null, fn (Builder $q, $release) => $q->where('release', $release));
    }

    /** p75 of the rows matched by $query, or null when there are none. */
    public function p75(Builder $query): ?float
    {
        $count = (clone $query)->count();

        if ($count === 0) {
            return null;
        }

        $value = (clone $query)->reorder()->orderBy('value')->offset((int) ceil($count * 0.75) - 1)->limit(1)->value('value');

        return $value === null ? null : (float) $value;
    }

    /**
     * p75, sample count and good / needs-improvement / poor shares for
     * each metric.
     *
     * @return array<string, array{p75: ?float, rating: ?string, samples: int, shares: array<string, float>}>
     */
    public function summary(Builder $base): array
    {
        $summary = [];

        foreach (array_keys(WebVital::METRICS) as $metric) {
            $query = (clone $base)->where('metric', $metric);
            $ratings = (clone $query)->select('rating', DB::raw('count(*) as total'))->groupBy('rating')->pluck('total', 'rating');
            $samples = (int) $ratings->sum();
            $p75 = $this->p75($query);

            $summary[$metric] = [
                'p75' => $p75,
                'rating' => $p75 === null ? null : WebVital::rate($metric, $p75),
                'samples' => $samples,
                'shares' => collect([WebVital::GOOD, WebVital::NEEDS_IMPROVEMENT, WebVital::POOR])
                    ->mapWithKeys(fn ($rating) => [$rating => $samples > 0 ? round(($ratings[$rating] ?? 0) / $samples * 100, 1) : 0.0])
                    ->all(),
            ];
        }

        return $summary;
    }

    /**
     * Daily p75 of one metric, one entry per day in the range (null on
     * days without data).
     *
     * @return array<string, ?float>
     */
    public function daily(Builder $base, string $metric, Carbon $from, Carbon $to): array
    {
        $byDay = [];

        (clone $base)->where('metric', $metric)
            ->select('id', 'occurred_at', 'value')
            ->lazyById(2000)
            ->each(function ($row) use (&$byDay) {
                $byDay[Carbon::parse($row->occurred_at)->toDateString()][] = (float) $row->value;
            });

        $series = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $values = $byDay[$day->toDateString()] ?? [];
            if ($values === []) {
                $series[$day->toDateString()] = null;

                continue;
            }
            sort($values);
            $series[$day->toDateString()] = round($values[(int) ceil(count($values) * 0.75) - 1], $metric === 'CLS' ? 3 : 0);
        }

        return $series;
    }

    /**
     * The busiest pages (or releases) with p75 of the three Core Web Vitals.
     *
     * @return list<array{value: string, loads: int, LCP: ?float, INP: ?float, CLS: ?float}>
     */
    public function breakdown(Builder $base, string $column, int $limit = 10): array
    {
        $top = (clone $base)->where('metric', 'LCP')->whereNotNull($column)
            ->toBase()
            ->select($column.' as bucket', DB::raw('count(*) as loads'), DB::raw('max(occurred_at) as latest'))
            ->groupBy($column)
            ->orderByDesc($column === 'release' ? 'latest' : 'loads')
            ->limit($limit)
            ->get();

        return $top->map(function ($row) use ($base, $column) {
            $item = ['value' => (string) $row->bucket, 'loads' => (int) $row->loads];

            foreach (['LCP', 'INP', 'CLS'] as $metric) {
                $item[$metric] = $this->p75((clone $base)->where($column, $row->bucket)->where('metric', $metric));
            }

            return $item;
        })->all();
    }
}
