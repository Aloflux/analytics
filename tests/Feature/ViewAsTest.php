<?php

namespace Tests\Feature;

use App\Models\AdminActivity;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViewAsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    public function test_admin_sees_the_app_as_the_user_and_can_go_back(): void
    {
        $admin = $this->admin();
        $site = Site::factory()->create(['name' => 'Customer Shop']);
        $user = $site->user;

        $this->actingAs($admin)
            ->post(route('admin.users.view-as', $user))
            ->assertRedirect(route('sites.index'));

        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'subject_id' => $user->id, 'action' => 'viewed_as']);

        $this->get(route('sites.index'))->assertOk()->assertSee('Customer Shop')->assertSee('Viewing as');
        $this->get(route('sites.show', $site))->assertOk();
        $this->get(route('sites.errors', $site))->assertOk();

        // Admin pages are closed while viewing as someone.
        $this->get(route('admin.users.index'))->assertForbidden();

        $this->post(route('view-as.stop'))->assertRedirect(route('admin.users.show', $user));
        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('sites.show', $site))->assertRedirect(route('admin.home'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_viewing_as_is_read_only(): void
    {
        $admin = $this->admin();
        $site = Site::factory()->create(['name' => 'Original']);

        $this->actingAs($admin)->post(route('admin.users.view-as', $site->user));

        $this->from(route('sites.edit', $site))
            ->patch(route('sites.update', $site), ['name' => 'Hacked', 'domain' => $site->domain])
            ->assertRedirect(route('sites.edit', $site))
            ->assertSessionHas('error');
        $this->delete(route('sites.destroy', $site))->assertSessionHas('error');
        $this->post(route('sites.members.store', $site), ['email' => 'x@example.com', 'role' => 'editor'])->assertSessionHas('error');
        $this->get(route('sites.export.download', [$site, 'pages']))->assertSessionHas('error');

        $this->assertSame('Original', $site->fresh()->name);
    }

    public function test_cannot_view_as_admins_suspended_accounts_or_self(): void
    {
        $admin = $this->admin();
        $other = $this->admin();
        $suspended = User::factory()->create(['suspended_at' => now()]);

        foreach ([$admin, $other, $suspended] as $target) {
            $this->actingAs($admin)
                ->post(route('admin.users.view-as', $target))
                ->assertSessionHas('error');
        }

        $this->assertSame(0, AdminActivity::where('action', 'viewed_as')->count());
    }

    public function test_only_super_admins_can_start_and_the_view_expires(): void
    {
        $user = User::factory()->create();
        $victim = User::factory()->create();
        $this->actingAs($user)->post(route('admin.users.view-as', $victim))->assertForbidden();

        $admin = $this->admin();
        $site = Site::factory()->create();
        $this->actingAs($admin)->post(route('admin.users.view-as', $site->user));

        $this->travel(61)->minutes();
        $this->get(route('sites.show', $site))->assertRedirect(route('admin.home'));
    }

    public function test_logging_out_while_viewing_signs_the_admin_out(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.users.view-as', $user));
        $this->post(route('logout'));

        $this->assertGuest();
        $this->assertNull(session('view_as'));
    }
}
