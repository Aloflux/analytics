<?php

namespace Tests\Feature;

use App\Models\AlertRule;
use App\Models\ErrorEvent;
use App\Models\ErrorGroup;
use App\Models\NotificationChannel;
use App\Models\Site;
use App\Services\Monitoring\AlertEvaluator;
use App\Services\Monitoring\UptimeMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationChannelsTest extends TestCase
{
    use RefreshDatabase;

    private const SLACK = 'https://hooks.slack.com/services/T000/B000/XXXX';

    private function channel(Site $site, string $type = 'slack', ?string $url = null, ?array $events = null): NotificationChannel
    {
        return $site->notificationChannels()->create([
            'type' => $type,
            'name' => ucfirst($type),
            'url' => $url ?? self::SLACK,
            'events' => $events ?? array_keys(NotificationChannel::EVENTS),
        ]);
    }

    public function test_owner_adds_a_slack_channel_and_the_url_is_encrypted(): void
    {
        $site = Site::factory()->create();

        $this->actingAs($site->user)->post(route('sites.channels.store', $site), [
            'type' => 'slack', 'name' => '#ops', 'url' => self::SLACK, 'events' => ['alert.firing', 'uptime.down'],
        ])->assertRedirect(route('sites.alerts', $site));

        $channel = NotificationChannel::sole();
        $this->assertSame('#ops', $channel->name);
        $this->assertSame(self::SLACK, $channel->url);
        $this->assertSame(['alert.firing', 'uptime.down'], $channel->events);
        $this->assertStringNotContainsString('hooks.slack.com', $channel->getRawOriginal('url'));

        $this->actingAs($site->user)->get(route('sites.alerts', $site))->assertOk()->assertSee('#ops')->assertDontSee('XXXX');
    }

    public function test_channel_urls_are_checked_per_type(): void
    {
        $site = Site::factory()->create();

        foreach ([
            ['slack', 'https://evil.example.com/services/x'],
            ['discord', 'https://hooks.slack.com/services/x'],
            ['webhook', 'http://example.com/hook'],
        ] as [$type, $url]) {
            $this->actingAs($site->user)->post(route('sites.channels.store', $site), [
                'type' => $type, 'url' => $url, 'events' => ['alert.firing'],
            ])->assertSessionHasErrors('url', null, 'channel');
        }

        $this->assertDatabaseCount('notification_channels', 0);
    }

    public function test_firing_alert_posts_to_slack_and_discord(): void
    {
        Notification::fake();
        Http::fake(['*' => Http::response('ok')]);

        $site = Site::factory()->create();
        $this->channel($site);
        $this->channel($site, 'discord', 'https://discord.com/api/webhooks/1/abc');
        $this->channel($site, 'webhook', 'https://hooks.example.com/x', ['uptime.down']); // not subscribed

        $rule = $site->alertRules()->create(['name' => 'Error spike', 'metric' => 'errors', 'operator' => 'above', 'threshold' => 0, 'window_minutes' => 15]);
        $group = ErrorGroup::create(['site_id' => $site->id, 'fingerprint' => 'f', 'type' => 'Error', 'message' => 'x', 'first_seen_at' => now(), 'last_seen_at' => now()]);
        ErrorEvent::create(['error_group_id' => $group->id, 'site_id' => $site->id, 'pathname' => '/', 'visitor_hash' => 'v', 'occurred_at' => now()]);

        app(AlertEvaluator::class)->evaluate($rule->load('site'));

        $this->assertSame(AlertRule::FIRING, $rule->fresh()->state);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === self::SLACK && str_contains($r['attachments'][0]['title'], 'Alert firing: Error spike'));
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://discord.com') && $r['embeds'][0]['title'] === 'Alert firing: Error spike');
        $this->assertTrue(NotificationChannel::where('type', 'slack')->sole()->last_ok);
    }

    public function test_webhooks_to_private_addresses_are_refused(): void
    {
        Http::fake();
        $site = Site::factory()->create();
        $channel = $this->channel($site, 'webhook', 'https://127.0.0.1/hook');

        $this->actingAs($site->user)->post(route('sites.channels.test', [$site, $channel]))->assertSessionHas('error');

        Http::assertNothingSent();
        $this->assertStringContainsString('private or reserved', $channel->fresh()->last_error);
    }

    public function test_generic_webhooks_are_signed(): void
    {
        // Skip the DNS lookup of the (fake) webhook host.
        config(['analytics.uptime.allow_private_hosts' => true]);
        Http::fake(['*' => Http::response('', 204)]);
        $site = Site::factory()->create(['domain' => 'example.com']);
        $channel = $this->channel($site, 'webhook', 'https://hooks.example.com/x');

        $this->withHeaders(['Origin' => 'https://example.com', 'User-Agent' => 'Mozilla/5.0 Chrome/120.0'])
            ->postJson('/api/collect/error', ['domain' => 'example.com', 'pathname' => '/', 'message' => 'boom', 'release' => '5.0'])
            ->assertNoContent();

        $this->assertNull($channel->fresh()->last_error);
        Http::assertSent(function (Request $r) use ($channel) {
            $expected = 'sha256='.hash_hmac('sha256', $r->header('X-Webhook-Timestamp')[0].'.'.$r->body(), $channel->secret);

            return $r->header('X-Webhook-Event')[0] === 'issue.new'
                && $r->header('X-Webhook-Signature')[0] === $expected
                && $r['data']['release'] === '5.0'
                && $r['site']['domain'] === 'example.com';
        });
    }

    public function test_uptime_down_posts_to_channels(): void
    {
        Notification::fake();
        config(['analytics.uptime.allow_private_hosts' => true, 'analytics.uptime.retry_delay_ms' => 0]);
        Http::fake([
            'hooks.slack.com/*' => Http::response('ok'),
            '*' => Http::response('', 503),
        ]);

        $site = Site::factory()->create(['domain' => 'example.com']);
        $this->channel($site, 'slack', self::SLACK, ['uptime.down']);

        app(UptimeMonitor::class)->check($site);

        Http::assertSent(fn (Request $r) => $r->url() === self::SLACK && $r['attachments'][0]['title'] === 'example.com is down');
    }

    public function test_test_button_reports_delivery_failures(): void
    {
        Http::fake(['*' => Http::response('no_service', 404)]);
        $site = Site::factory()->create();
        $channel = $this->channel($site);

        $this->actingAs($site->user)->post(route('sites.channels.test', [$site, $channel]))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'HTTP 404'));

        $this->assertFalse($channel->fresh()->last_ok);
        $this->assertStringContainsString('no_service', $channel->fresh()->last_error);
    }

    public function test_strangers_cannot_manage_channels(): void
    {
        $site = Site::factory()->create();
        $channel = $this->channel($site);
        $stranger = Site::factory()->create()->user;

        $this->actingAs($stranger)->post(route('sites.channels.store', $site), ['type' => 'slack', 'url' => self::SLACK, 'events' => ['alert.firing']])->assertForbidden();
        $this->actingAs($stranger)->delete(route('sites.channels.destroy', [$site, $channel]))->assertForbidden();
        $this->actingAs($stranger)->post(route('sites.channels.test', [$site, $channel]))->assertForbidden();
    }
}
