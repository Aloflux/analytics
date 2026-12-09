<?php

namespace Tests\Feature;

use App\Models\AlertRule;
use App\Models\Site;
use App\Models\SiteMember;
use App\Models\User;
use App\Notifications\AlertStateChanged;
use App\Notifications\SiteShared;
use App\Services\Monitoring\AlertEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SiteMembersTest extends TestCase
{
    use RefreshDatabase;

    private function share(Site $site, User $user, string $role): SiteMember
    {
        return $site->members()->create(['user_id' => $user->id, 'role' => $role]);
    }

    public function test_owner_adds_someone_by_email(): void
    {
        Notification::fake();
        $site = Site::factory()->create();
        $colleague = User::factory()->create(['email' => 'sam@example.com']);

        $this->actingAs($site->user)
            ->post(route('sites.members.store', $site), ['email' => 'SAM@example.com', 'role' => 'viewer'])
            ->assertSessionHasNoErrors();

        $this->assertSame('viewer', $site->roleOf($colleague));
        Notification::assertSentTo($colleague, SiteShared::class);

        $this->actingAs($site->user)->get(route('sites.members', $site))->assertOk()->assertSee('sam@example.com');
    }

    public function test_adding_unknown_or_invalid_people_fails(): void
    {
        $site = Site::factory()->create();
        $admin = User::factory()->create(['is_super_admin' => true]);
        $existing = User::factory()->create();
        $this->share($site, $existing, 'viewer');

        foreach (['nobody@example.com', $site->user->email, $admin->email, $existing->email] as $email) {
            $this->actingAs($site->user)
                ->post(route('sites.members.store', $site), ['email' => $email, 'role' => 'editor'])
                ->assertSessionHasErrors('email', null, 'member');
        }

        $this->assertSame(1, $site->members()->count());
    }

    public function test_viewers_can_see_reports_but_not_change_anything(): void
    {
        $site = Site::factory()->create();
        $viewer = User::factory()->create();
        $this->share($site, $viewer, 'viewer');

        foreach (['sites.show', 'sites.errors', 'sites.uptime', 'sites.alerts', 'sites.vitals', 'sites.members', 'sites.export'] as $route) {
            $this->actingAs($viewer)->get(route($route, $site))->assertOk();
        }

        $this->actingAs($viewer)->get(route('sites.edit', $site))->assertForbidden();
        $this->actingAs($viewer)->put(route('sites.update', $site), ['name' => 'x', 'timezone' => 'UTC'])->assertForbidden();
        $this->actingAs($viewer)->post(route('sites.alerts.store', $site), ['metric' => 'errors', 'operator' => 'above', 'threshold' => 1, 'window_minutes' => 15])->assertForbidden();
        $this->actingAs($viewer)->delete(route('sites.destroy', $site))->assertForbidden();

        $this->actingAs($viewer)->get(route('sites.index'))->assertOk()->assertSee($site->name)->assertSee('Viewer');
    }

    public function test_editors_can_edit_but_not_delete_or_share(): void
    {
        $site = Site::factory()->create();
        $editor = User::factory()->create();
        $this->share($site, $editor, 'editor');
        $other = User::factory()->create();

        $this->actingAs($editor)->get(route('sites.edit', $site))->assertOk()->assertDontSee('Danger zone');
        $this->actingAs($editor)->post(route('sites.alerts.store', $site), ['metric' => 'errors', 'operator' => 'above', 'threshold' => 1, 'window_minutes' => 15])->assertRedirect();
        $this->assertSame(1, $site->alertRules()->count());

        $this->actingAs($editor)->delete(route('sites.destroy', $site))->assertForbidden();
        $this->actingAs($editor)->post(route('sites.members.store', $site), ['email' => $other->email, 'role' => 'viewer'])->assertForbidden();
    }

    public function test_owner_changes_roles_and_removes_people(): void
    {
        $site = Site::factory()->create();
        $member = $this->share($site, User::factory()->create(), 'viewer');

        $this->actingAs($site->user)->patch(route('sites.members.update', [$site, $member]), ['role' => 'editor']);
        $this->assertSame('editor', $member->fresh()->role);

        $this->actingAs($site->user)->delete(route('sites.members.destroy', [$site, $member]));
        $this->assertDatabaseCount('site_members', 0);
    }

    public function test_members_can_leave_but_not_remove_others(): void
    {
        $site = Site::factory()->create();
        $me = User::factory()->create();
        $mine = $this->share($site, $me, 'editor');
        $theirs = $this->share($site, User::factory()->create(), 'viewer');

        $this->actingAs($me)->delete(route('sites.members.destroy', [$site, $theirs]))->assertForbidden();
        $this->actingAs($me)->delete(route('sites.members.destroy', [$site, $mine]))->assertRedirect(route('sites.index'));

        $this->assertNull($site->roleOf($me));
        $this->actingAs($me)->get(route('sites.show', $site))->assertForbidden();
    }

    public function test_editors_get_alert_emails_and_viewers_do_not(): void
    {
        Notification::fake();
        $site = Site::factory()->create();
        $editor = User::factory()->create();
        $viewer = User::factory()->create();
        $this->share($site, $editor, 'editor');
        $this->share($site, $viewer, 'viewer');

        $rule = $site->alertRules()->create(['name' => 'Quiet', 'metric' => 'pageviews', 'operator' => 'below', 'threshold' => 1, 'window_minutes' => 15]);
        app(AlertEvaluator::class)->evaluate($rule->load('site'));

        $this->assertSame(AlertRule::FIRING, $rule->fresh()->state);
        Notification::assertSentTo([$site->user, $editor], AlertStateChanged::class);
        Notification::assertNotSentTo($viewer, AlertStateChanged::class);
    }
}
