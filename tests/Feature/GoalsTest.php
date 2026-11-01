<?php

namespace Tests\Feature;

use App\Models\CustomEvent;
use App\Models\Goal;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalsTest extends TestCase
{
    use RefreshDatabase;

    private function track(string $name, array $props = [], string $ip = '1.1.1.1'): void
    {
        $this->withHeaders(['Origin' => 'https://example.com'])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/collect/event', ['domain' => 'example.com', 'pathname' => '/pricing', 'name' => $name, 'props' => $props])
            ->assertNoContent();
    }

    private function visit(string $path, string $ip): void
    {
        $this->withHeaders(['Origin' => 'https://example.com'])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/collect', ['domain' => 'example.com', 'pathname' => $path])
            ->assertNoContent();
    }

    public function test_custom_events_are_recorded_with_sanitised_props(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->track('Signup', ['plan' => 'pro', 'seats' => 3, 'nested' => ['x' => 1], 'ok' => true]);

        $event = CustomEvent::sole();
        $this->assertSame($site->id, $event->site_id);
        $this->assertSame('Signup', $event->name);
        $this->assertSame('/pricing', $event->pathname);
        $this->assertSame(['plan' => 'pro', 'seats' => '3', 'ok' => 'true'], $event->props);
    }

    public function test_events_for_unknown_sites_are_ignored(): void
    {
        $this->track('Signup');

        $this->assertDatabaseCount('custom_events', 0);
    }

    public function test_owner_can_add_and_remove_goals(): void
    {
        $site = Site::factory()->create();

        $this->actingAs($site->user)->post(route('sites.goals.store', $site), ['type' => 'page', 'match' => 'thank-you'])
            ->assertRedirect(route('sites.edit', $site));
        $this->actingAs($site->user)->post(route('sites.goals.store', $site), ['type' => 'event', 'match' => 'Signup', 'name' => 'Signups']);

        $this->assertDatabaseHas('goals', ['site_id' => $site->id, 'type' => 'page', 'match' => '/thank-you', 'name' => 'Visit /thank-you']);
        $goal = Goal::where('match', 'Signup')->sole();
        $this->assertSame('Signups', $goal->name);

        $this->actingAs($site->user)->post(route('sites.goals.store', $site), ['type' => 'event', 'match' => 'Signup'])
            ->assertSessionHasErrorsIn('goal', 'match');

        $this->actingAs($site->user)->delete(route('sites.goals.destroy', [$site, $goal]))->assertRedirect();
        $this->assertModelMissing($goal);
    }

    public function test_other_users_cannot_manage_goals(): void
    {
        $site = Site::factory()->create();
        $goal = $site->goals()->create(['name' => 'x', 'type' => 'event', 'match' => 'x']);

        $this->actingAs(User::factory()->create())
            ->post(route('sites.goals.store', $site), ['type' => 'event', 'match' => 'y'])
            ->assertForbidden();
        $this->actingAs(User::factory()->create())
            ->delete(route('sites.goals.destroy', [$site, $goal]))
            ->assertForbidden();
    }

    public function test_dashboard_shows_goal_conversions(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $site->goals()->create(['name' => 'Signups', 'type' => 'event', 'match' => 'Signup']);
        $site->goals()->create(['name' => 'Docs readers', 'type' => 'page', 'match' => '/docs/*']);

        foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3', '4.4.4.4'] as $ip) {
            $this->visit('/', $ip);
        }
        $this->visit('/docs/install', '1.1.1.1');
        $this->track('Signup', ip: '1.1.1.1');
        $this->track('Signup', ip: '1.1.1.1');
        $this->track('Signup', ip: '2.2.2.2');

        $this->actingAs($site->user)->get(route('sites.show', $site))
            ->assertOk()
            ->assertSee('Goals')
            ->assertSeeInOrder(['Signups', '2 · 50%'])
            ->assertSeeInOrder(['Docs readers', '1 · 25%'])
            ->assertSee('Custom events');
    }

    public function test_goal_conversions_respect_traffic_filters(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $site->goals()->create(['name' => 'Signups', 'type' => 'event', 'match' => 'Signup']);

        $this->visit('/a', '1.1.1.1');
        $this->visit('/b', '2.2.2.2');
        $this->track('Signup', ip: '2.2.2.2');

        $this->actingAs($site->user)->get(route('sites.show', [$site, 'path' => '/a']))
            ->assertOk()
            ->assertSeeInOrder(['Signups', '0 · 0%']);
    }
}
