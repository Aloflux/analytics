<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\UptimeIncident;
use App\Notifications\SiteDown;
use App\Notifications\SiteRecovered;
use App\Services\Monitoring\UptimeMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UptimeMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['analytics.uptime.allow_private_hosts' => true, 'analytics.uptime.retry_delay_ms' => 0]);
        Notification::fake();
    }

    public function test_successful_check_marks_site_up(): void
    {
        Http::fake(['https://example.com' => Http::response('ok', 200)]);
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->artisan('monitor:uptime')->assertSuccessful();

        $site->refresh();
        $this->assertSame('up', $site->uptime_status);
        $this->assertNotNull($site->uptime_checked_at);
        $this->assertDatabaseHas('uptime_checks', ['site_id' => $site->id, 'is_up' => true, 'status_code' => 200]);
        $this->assertDatabaseCount('uptime_incidents', 0);
        Notification::assertNothingSent();
    }

    public function test_downtime_opens_and_recovery_closes_an_incident(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $status = 503;
        Http::fake(['https://example.com' => function () use (&$status) {
            return Http::response('', $status);
        }]);

        app(UptimeMonitor::class)->check($site);

        $site->refresh();
        $this->assertSame('down', $site->uptime_status);
        $incident = UptimeIncident::sole();
        $this->assertNull($incident->resolved_at);
        $this->assertSame(503, $incident->status_code);
        Notification::assertSentTo($site->user, SiteDown::class);

        // Still down: no second incident, no second alert.
        app(UptimeMonitor::class)->check($site->refresh());
        $this->assertSame(1, UptimeIncident::count());
        Notification::assertSentToTimes($site->user, SiteDown::class, 1);

        $status = 200;
        app(UptimeMonitor::class)->check($site->refresh());

        $this->assertSame('up', $site->fresh()->uptime_status);
        $this->assertNotNull($incident->fresh()->resolved_at);
        Notification::assertSentTo($site->user, SiteRecovered::class);
    }

    public function test_failure_is_retried_before_marking_down(): void
    {
        Http::fakeSequence('https://example.com')->push('down', 500)->push('ok', 200);
        $site = Site::factory()->create(['domain' => 'example.com']);

        app(UptimeMonitor::class)->check($site);

        $this->assertSame('up', $site->fresh()->uptime_status);
        $this->assertDatabaseCount('uptime_incidents', 0);
    }

    public function test_alerts_can_be_turned_off(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $site = Site::factory()->create(['domain' => 'example.com', 'uptime_alerts_enabled' => false]);

        app(UptimeMonitor::class)->check($site);

        $this->assertSame('down', $site->fresh()->uptime_status);
        Notification::assertNothingSent();
    }

    public function test_only_due_and_enabled_sites_are_checked(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        Site::factory()->create(['domain' => 'fresh.com', 'uptime_checked_at' => now()]);
        Site::factory()->create(['domain' => 'paused.com', 'uptime_enabled' => false]);
        $due = Site::factory()->create(['domain' => 'due.com', 'uptime_checked_at' => now()->subHour()]);

        $this->assertSame([$due->id], app(UptimeMonitor::class)->dueSites()->pluck('id')->all());
    }

    public function test_private_addresses_are_refused(): void
    {
        config(['analytics.uptime.allow_private_hosts' => false]);
        $monitor = app(UptimeMonitor::class);

        $this->assertNotNull($monitor->blockedReason('http://127.0.0.1'));
        $this->assertNotNull($monitor->blockedReason('http://10.0.0.5/admin'));
        $this->assertNotNull($monitor->blockedReason('http://169.254.169.254/latest/meta-data'));
        $this->assertNotNull($monitor->blockedReason('ftp://8.8.8.8'));
        $this->assertNull($monitor->blockedReason('https://8.8.8.8'));
    }

    public function test_owner_can_view_uptime_page(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $site = Site::factory()->create(['domain' => 'example.com']);
        app(UptimeMonitor::class)->check($site);

        $this->actingAs($site->user)->get(route('sites.uptime', $site))
            ->assertOk()
            ->assertSee('Operational')
            ->assertSee('Last 90 days')
            ->assertSee('No downtime recorded.');
    }

    public function test_monitoring_settings_are_saved_and_url_must_be_on_the_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $base = ['name' => 'Example', 'timezone' => 'UTC', 'monitoring' => 1];

        $this->actingAs($site->user)->put(route('sites.update', $site), $base + ['uptime_url' => 'https://evil.test/'])
            ->assertSessionHasErrors('uptime_url');

        $this->actingAs($site->user)->put(route('sites.update', $site), $base + [
            'uptime_url' => 'https://status.example.com/health',
            'error_tracking_enabled' => '0',
            'uptime_enabled' => '1',
            'uptime_alerts_enabled' => '0',
        ])->assertSessionHasNoErrors();

        $site->refresh();
        $this->assertSame('https://status.example.com/health', $site->uptime_url);
        $this->assertFalse($site->error_tracking_enabled);
        $this->assertTrue($site->uptime_enabled);
        $this->assertFalse($site->uptime_alerts_enabled);
    }

    public function test_a_500_on_an_extra_page_marks_the_site_down(): void
    {
        Http::fake([
            'https://example.com/checkout' => Http::response('boom', 500),
            'https://example.com' => Http::response('ok', 200),
        ]);
        $site = Site::factory()->create(['domain' => 'example.com', 'uptime_paths' => ['https://example.com/checkout']]);

        app(UptimeMonitor::class)->check($site);

        $site->refresh();
        $this->assertSame('down', $site->uptime_status);
        $incident = UptimeIncident::sole();
        $this->assertSame(500, $incident->status_code);
        $this->assertStringContainsString('HTTP 500', $incident->cause);
        $this->assertStringContainsString('https://example.com/checkout', $incident->cause);
        $this->assertDatabaseHas('uptime_checks', ['site_id' => $site->id, 'is_up' => false, 'url' => 'https://example.com/checkout']);
        Notification::assertSentTo($site->user, SiteDown::class);
    }

    public function test_site_is_up_when_every_page_is_up(): void
    {
        Http::fake(['https://example.com*' => Http::response('ok', 200)]);
        $site = Site::factory()->create(['domain' => 'example.com', 'uptime_paths' => ['https://example.com/checkout', 'https://example.com/api/health']]);

        app(UptimeMonitor::class)->check($site);

        $this->assertSame('up', $site->fresh()->uptime_status);
        Http::assertSentCount(3);
    }

    public function test_extra_pages_are_saved_from_paths_and_must_be_on_the_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $base = ['name' => 'Example', 'timezone' => 'UTC', 'monitoring' => 1, 'uptime_enabled' => '1'];

        $this->actingAs($site->user)->put(route('sites.update', $site), $base + ['uptime_paths' => "/checkout\nhttps://evil.test/x"])
            ->assertSessionHasErrors('uptime_paths');

        $this->actingAs($site->user)->put(route('sites.update', $site), $base + ['uptime_paths' => "/checkout\n\nhttps://api.example.com/health\n/checkout"])
            ->assertSessionHasNoErrors();

        $this->assertSame(['https://example.com/checkout', 'https://api.example.com/health'], $site->fresh()->uptime_paths);

        $this->actingAs($site->user)->put(route('sites.update', $site), $base + ['uptime_paths' => ''])->assertSessionHasNoErrors();
        $this->assertNull($site->fresh()->uptime_paths);
    }

    public function test_failing_page_text_is_kept_on_the_incident(): void
    {
        Http::fake(['https://example.com' => Http::response(
            '<!DOCTYPE html><html><head><title>Server Error</title><style>body{}</style></head><body><script>x()</script><h1>500</h1><p>SQLSTATE[HY000] [2002] Connection refused</p></body></html>',
            500,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        )]);
        $site = Site::factory()->create(['domain' => 'example.com']);

        app(UptimeMonitor::class)->check($site);

        $incident = UptimeIncident::sole();
        $this->assertSame('Server Error — 500 SQLSTATE[HY000] [2002] Connection refused', $incident->response_excerpt);
        $this->assertDatabaseHas('uptime_checks', ['site_id' => $site->id, 'response_excerpt' => $incident->response_excerpt]);

        $this->actingAs($site->user)->get(route('sites.uptime', $site))->assertOk()->assertSee('Connection refused');
    }

    public function test_json_error_bodies_are_kept_as_is(): void
    {
        Http::fake(['https://example.com' => Http::response(['message' => 'Database is down'], 503)]);
        $site = Site::factory()->create(['domain' => 'example.com']);

        app(UptimeMonitor::class)->check($site);

        $this->assertSame('{"message":"Database is down"}', UptimeIncident::sole()->response_excerpt);
    }
}
