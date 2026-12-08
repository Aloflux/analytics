<?php

namespace Tests\Feature;

use App\Models\AlertRule;
use App\Models\ErrorEvent;
use App\Models\ErrorGroup;
use App\Models\Site;
use App\Notifications\AlertStateChanged;
use App\Services\Monitoring\AlertEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AlertRulesTest extends TestCase
{
    use RefreshDatabase;

    private function addErrors(Site $site, int $count): void
    {
        $group = ErrorGroup::create([
            'site_id' => $site->id, 'fingerprint' => sha1((string) rand()), 'type' => 'Error', 'message' => 'x',
            'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);

        for ($i = 0; $i < $count; $i++) {
            ErrorEvent::create([
                'error_group_id' => $group->id, 'site_id' => $site->id, 'pathname' => '/',
                'visitor_hash' => md5((string) $i), 'occurred_at' => now()->subMinute(),
            ]);
        }
    }

    public function test_owner_can_create_pause_and_delete_rules(): void
    {
        $site = Site::factory()->create();

        $this->actingAs($site->user)->post(route('sites.alerts.store', $site), [
            'metric' => 'errors', 'operator' => 'above', 'threshold' => 5, 'window_minutes' => 15,
        ])->assertRedirect(route('sites.alerts', $site));

        $rule = AlertRule::sole();
        $this->assertSame('JavaScript errors above 5 over 15 minutes', $rule->name);
        $this->assertSame('ok', $rule->state);

        $this->actingAs($site->user)->get(route('sites.alerts', $site))->assertOk()->assertSee('JavaScript errors above 5');

        $this->actingAs($site->user)->patch(route('sites.alerts.update', [$site, $rule]), ['enabled' => 0]);
        $this->assertFalse($rule->fresh()->enabled);

        $this->actingAs($site->user)->delete(route('sites.alerts.destroy', [$site, $rule]));
        $this->assertDatabaseCount('alert_rules', 0);
    }

    public function test_rule_fires_and_resolves_with_notifications(): void
    {
        Notification::fake();
        $site = Site::factory()->create();
        $rule = $site->alertRules()->create(['name' => 'Error spike', 'metric' => 'errors', 'operator' => 'above', 'threshold' => 2, 'window_minutes' => 15]);

        $this->addErrors($site, 3);
        app(AlertEvaluator::class)->evaluate($rule->fresh());

        $this->assertSame('firing', $rule->fresh()->state);
        $this->assertSame(3.0, $rule->fresh()->last_value);
        Notification::assertSentTo($site->user, AlertStateChanged::class, fn ($n) => $n->firing);

        ErrorEvent::query()->update(['occurred_at' => now()->subHour()]);
        $this->artisan('monitor:alerts')->assertSuccessful();

        $this->assertSame('ok', $rule->fresh()->state);
        Notification::assertSentTo($site->user, AlertStateChanged::class, fn ($n) => ! $n->firing);
        Notification::assertCount(2);
    }

    public function test_uptime_metrics_without_checks_report_no_data(): void
    {
        $site = Site::factory()->create();
        $rule = $site->alertRules()->create(['name' => 'Slow', 'metric' => 'response_time', 'operator' => 'above', 'threshold' => 500, 'window_minutes' => 15]);

        app(AlertEvaluator::class)->evaluate($rule);

        $this->assertSame('no_data', $rule->fresh()->state);
    }

    public function test_other_users_cannot_manage_rules(): void
    {
        $site = Site::factory()->create();
        $intruder = \App\Models\User::factory()->create();

        $this->actingAs($intruder)->get(route('sites.alerts', $site))->assertForbidden();
        $this->actingAs($intruder)->post(route('sites.alerts.store', $site), [
            'metric' => 'errors', 'operator' => 'above', 'threshold' => 5, 'window_minutes' => 15,
        ])->assertForbidden();
    }
}
