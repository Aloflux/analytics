<?php

namespace Tests\Feature;

use App\Models\DailyStat;
use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_country_names(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        Event::factory()->for($site)->create([
            'country_code' => 'UG',
            'occurred_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('sites.show', $site))
            ->assertOk()
            ->assertSee('Uganda')
            ->assertDontSee('>UG<', false);
    }

    public function test_owner_can_view_their_site_dashboard(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        Event::factory()->for($site)->count(3)->create(['occurred_at' => now()]);

        $response = $this->actingAs($user)->get(route('sites.show', $site));

        $response->assertOk();
        $response->assertSee($site->name);
        $response->assertSee('Visitors');
        $response->assertSee('Tracking snippet');
        $response->assertSee('Top pages');
        $response->assertSee('Last 7 days');
        $response->assertSee('Yesterday');
        $response->assertSee('This month');
        $response->assertSee('All pages');
        $response->assertSee('UTM source');
    }

    public function test_dashboard_can_filter_traffic_by_path(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        Event::factory()->for($site)->count(3)->create(['pathname' => '/', 'occurred_at' => now()]);
        Event::factory()->for($site)->create(['pathname' => '/pricing', 'occurred_at' => now()]);

        $response = $this->actingAs($user)->get(route('sites.show', [$site, 'path' => '/pricing']));

        $response->assertOk();
        $response->assertSee('Clear traffic filters');
        $this->assertEquals(1, $response->viewData('overview')['pageviews']);
        $this->assertEquals(1, $response->viewData('overview')['visitors']);
    }

    public function test_range_filters_include_today_and_unaggregated_history(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        $yesterday = now()->subDay();

        Event::factory()->for($site)->create([
            'visitor_hash' => str_repeat('a', 32),
            'session_id' => str_repeat('1', 32),
            'pathname' => '/about',
            'occurred_at' => $yesterday,
        ]);
        Event::factory()->for($site)->create([
            'visitor_hash' => str_repeat('b', 32),
            'session_id' => str_repeat('2', 32),
            'pathname' => '/about',
            'occurred_at' => $yesterday,
        ]);
        Event::factory()->for($site)->create([
            'visitor_hash' => str_repeat('c', 32),
            'session_id' => str_repeat('3', 32),
            'pathname' => '/',
            'occurred_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('sites.show', [$site, 'range' => '7d']));

        $response->assertOk();
        $this->assertSame(3, $response->viewData('overview')['visitors']);
        $this->assertSame(3, $response->viewData('overview')['pageviews']);
        $this->assertSame(2, $response->viewData('timeseries')[$yesterday->toDateString()]);
        $this->assertSame(1, $response->viewData('timeseries')[now()->toDateString()]);
        $this->assertSame(2, collect($response->viewData('topPages'))->firstWhere('value', '/about')->pageviews);
        $this->assertSame(1, collect($response->viewData('topPages'))->firstWhere('value', '/')->pageviews);
    }

    public function test_yesterday_range_reads_raw_events_when_rollups_are_missing(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();

        Event::factory()->for($site)->count(4)->create(['occurred_at' => now()->subDay()]);
        Event::factory()->for($site)->create(['occurred_at' => now()]);

        $response = $this->actingAs($user)->get(route('sites.show', [$site, 'range' => 'yesterday']));

        $response->assertOk();
        $this->assertSame(4, $response->viewData('overview')['pageviews']);
    }

    public function test_aggregated_days_are_not_double_counted_with_today(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        $yesterday = now()->subDay();

        Event::factory()->for($site)->count(2)->create(['occurred_at' => $yesterday]);
        DailyStat::query()->create([
            'site_id' => $site->id,
            'date' => $yesterday->toDateString(),
            'visitors' => 2,
            'pageviews' => 2,
            'sessions' => 2,
            'bounces' => 2,
            'total_duration_seconds' => 0,
        ]);
        Event::factory()->for($site)->create(['occurred_at' => now()]);

        $response = $this->actingAs($user)->get(route('sites.show', [$site, 'range' => '7d']));

        $response->assertOk();
        $this->assertSame(3, $response->viewData('overview')['pageviews']);
        $this->assertSame(2, $response->viewData('timeseries')[$yesterday->toDateString()]);
        $this->assertSame(1, $response->viewData('timeseries')[now()->toDateString()]);
    }

    public function test_dashboard_supports_yesterday_and_custom_ranges(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('sites.show', [$site, 'range' => 'yesterday']))
            ->assertOk()
            ->assertSee('Yesterday');

        $this->actingAs($user)
            ->get(route('sites.show', [
                $site,
                'range' => 'custom',
                'from' => now()->subDays(3)->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Apply dates');
    }

    public function test_custom_range_can_open_history_older_than_one_year(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        $past = now()->subMonths(18)->startOfDay();

        DailyStat::query()->create([
            'site_id' => $site->id,
            'date' => $past->toDateString(),
            'visitors' => 5,
            'pageviews' => 11,
            'sessions' => 5,
            'bounces' => 2,
            'total_duration_seconds' => 100,
        ]);

        $response = $this->actingAs($user)->get(route('sites.show', [
            $site,
            'range' => 'custom',
            'from' => $past->toDateString(),
            'to' => $past->toDateString(),
        ]));

        $response->assertOk();
        $this->assertSame($past->toDateString(), $response->viewData('from')->toDateString());
        $this->assertSame(11, $response->viewData('overview')['pageviews']);
        $this->assertSame(5, $response->viewData('timeseries')[$past->toDateString()]);
    }

    public function test_all_time_range_includes_history_beyond_twelve_months(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        $past = now()->subMonths(18)->startOfDay();

        DailyStat::query()->create([
            'site_id' => $site->id,
            'date' => $past->toDateString(),
            'visitors' => 4,
            'pageviews' => 9,
            'sessions' => 4,
            'bounces' => 1,
            'total_duration_seconds' => 40,
        ]);
        Event::factory()->for($site)->create(['occurred_at' => now()]);

        $response = $this->actingAs($user)->get(route('sites.show', [$site, 'range' => 'all']));

        $response->assertOk();
        $response->assertSee('All time');
        $this->assertSame($past->toDateString(), $response->viewData('from')->toDateString());
        $this->assertSame(10, $response->viewData('overview')['pageviews']);
        $this->assertSame(4, $response->viewData('timeseries')[$past->toDateString()]);
    }

    public function test_owner_sees_site_cards_on_the_index(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();
        Event::factory()->for($site)->count(2)->create(['occurred_at' => now()]);

        $response = $this->actingAs($user)->get(route('sites.index'));

        $response->assertOk();
        $response->assertSee($site->name);
        $response->assertSee($site->domain);
        $response->assertSee('2 views today');
        $response->assertSee('Workspace');
        $response->assertSee('Add site');
        $response->assertSee('Profile');
        $response->assertSee('Log out');
    }

    public function test_a_user_cannot_view_someone_elses_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $site = Site::factory()->for($owner)->create();

        $this->actingAs($intruder)->get(route('sites.show', $site))->assertForbidden();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $site = Site::factory()->create();

        $this->get(route('sites.show', $site))->assertRedirect(route('login'));
    }

    public function test_create_and_edit_pages_render(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();

        $this->actingAs($user)->get(route('sites.create'))
            ->assertOk()
            ->assertSee('Add a site');

        $this->actingAs($user)->get(route('sites.edit', $site))
            ->assertOk()
            ->assertSee('Site settings')
            ->assertSee($site->domain);
    }
}
