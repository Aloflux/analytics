<?php

namespace Tests\Feature;

use App\Models\DailyStat;
use App\Models\Event;
use App\Models\Site;
use App\Models\StatBreakdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AggregateDailyStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_rolls_up_events_into_daily_stats_and_breakdowns(): void
    {
        $site = Site::factory()->create();
        $date = Carbon::yesterday();

        // Visitor A: two pageviews in one session (not a bounce).
        Event::factory()->for($site)->create([
            'visitor_hash' => 'aaa', 'session_id' => 'sess-a', 'pathname' => '/',
            'occurred_at' => $date->copy()->setTime(10, 0), 'is_new_visitor' => true, 'is_new_session' => true,
        ]);
        Event::factory()->for($site)->create([
            'visitor_hash' => 'aaa', 'session_id' => 'sess-a', 'pathname' => '/pricing',
            'occurred_at' => $date->copy()->setTime(10, 5),
        ]);

        // Visitor B: single pageview (a bounce).
        Event::factory()->for($site)->create([
            'visitor_hash' => 'bbb', 'session_id' => 'sess-b', 'pathname' => '/',
            'occurred_at' => $date->copy()->setTime(11, 0), 'is_new_visitor' => true, 'is_new_session' => true,
        ]);

        $this->artisan('analytics:aggregate', ['date' => $date->toDateString()])->assertSuccessful();

        $stat = DailyStat::where('site_id', $site->id)->first();
        $this->assertSame(2, $stat->visitors);
        $this->assertSame(3, $stat->pageviews);
        $this->assertSame(2, $stat->sessions);
        $this->assertSame(1, $stat->bounces);

        $pages = StatBreakdown::where('site_id', $site->id)->where('dimension', 'page')->pluck('visitors', 'value');
        $this->assertSame(2, $pages['/']);
        $this->assertSame(1, $pages['/pricing']);
    }

    public function test_it_catches_up_every_unaggregated_past_day(): void
    {
        $site = Site::factory()->create();
        $threeDaysAgo = Carbon::today()->subDays(3);
        $yesterday = Carbon::yesterday();

        Event::factory()->for($site)->create(['occurred_at' => $threeDaysAgo->copy()->setTime(9, 0)]);
        Event::factory()->for($site)->create(['occurred_at' => $yesterday->copy()->setTime(11, 0)]);
        Event::factory()->for($site)->create(['occurred_at' => now()]);

        $this->artisan('analytics:aggregate')->assertSuccessful();

        $this->assertTrue(DailyStat::where('site_id', $site->id)->whereDate('date', $threeDaysAgo)->exists());
        $this->assertTrue(DailyStat::where('site_id', $site->id)->whereDate('date', $yesterday)->exists());
        $this->assertFalse(DailyStat::where('site_id', $site->id)->whereDate('date', today())->exists());
        $this->assertSame(2, DailyStat::where('site_id', $site->id)->count());
    }

    public function test_it_skips_days_that_are_already_rolled_up(): void
    {
        $site = Site::factory()->create();
        $yesterday = Carbon::yesterday();

        Event::factory()->for($site)->create(['occurred_at' => $yesterday->copy()->setTime(10, 0)]);
        DailyStat::query()->create([
            'site_id' => $site->id,
            'date' => $yesterday->toDateString(),
            'visitors' => 1,
            'pageviews' => 1,
            'sessions' => 1,
            'bounces' => 1,
            'total_duration_seconds' => 0,
        ]);

        $this->artisan('analytics:aggregate')
            ->expectsOutput('Nothing to aggregate.')
            ->assertSuccessful();

        $this->assertSame(1, DailyStat::where('site_id', $site->id)->count());
    }
}
