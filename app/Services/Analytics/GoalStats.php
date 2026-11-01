<?php

namespace App\Services\Analytics;

use App\Models\Goal;
use App\Models\Site;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Goal conversions and custom-event breakdowns, read from raw rows
 * (`custom_events` for event goals, `events` for page goals). A visitor
 * "converts" when they complete the goal at least once in the range;
 * the rate is converted visitors / all visitors in the same range and
 * segment.
 *
 * Traffic filters (page, source, country, …) live on pageviews, so with
 * filters active, event goals only count visitors who also have a
 * matching pageview in the range.
 */
class GoalStats
{
    public function __construct(private readonly StatsRepository $stats)
    {
    }

    /**
     * @return array<int, object{goal: Goal, visitors: int, completions: int, conversion_rate: float}>
     */
    public function conversions(Site $site, Carbon $from, Carbon $to, array $filters, int $totalVisitors): array
    {
        return $site->goals()->orderBy('name')->get()
            ->map(function (Goal $goal) use ($site, $from, $to, $filters, $totalVisitors) {
                $row = $this->completionQuery($goal, $site, $from, $to, $filters)
                    ->selectRaw('count(distinct visitor_hash) as visitors, count(*) as completions')
                    ->first();

                $visitors = (int) ($row->visitors ?? 0);

                return (object) [
                    'goal' => $goal,
                    'visitors' => $visitors,
                    'completions' => (int) ($row->completions ?? 0),
                    'conversion_rate' => $totalVisitors > 0 ? round($visitors / $totalVisitors * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('visitors')
            ->values()
            ->all();
    }

    /** @return array<int, object{value: string, visitors: int, pageviews: int}> */
    public function topEvents(Site $site, Carbon $from, Carbon $to, array $filters = [], int $limit = 10): array
    {
        return $this->customEvents($site, $from, $to, $filters)
            ->selectRaw('name as value, count(distinct visitor_hash) as visitors, count(*) as pageviews')
            ->groupBy('name')
            ->orderByDesc('visitors')
            ->limit($limit)
            ->get()
            ->all();
    }

    private function completionQuery(Goal $goal, Site $site, Carbon $from, Carbon $to, array $filters): Builder
    {
        if ($goal->type === Goal::TYPE_PAGE) {
            return $this->stats->filteredEvents($site, $from, $to, $filters)
                ->whereRaw("pathname like ? escape '\\'", [$goal->likePattern()]);
        }

        return $this->customEvents($site, $from, $to, $filters)->where('name', $goal->match);
    }

    private function customEvents(Site $site, Carbon $from, Carbon $to, array $filters): Builder
    {
        $query = DB::table('custom_events')
            ->where('site_id', $site->id)
            ->whereBetween('occurred_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);

        if ($filters !== []) {
            $query->whereIn(
                'visitor_hash',
                $this->stats->filteredEvents($site, $from, $to, $filters)->select('visitor_hash')->distinct(),
            );
        }

        return $query;
    }
}
