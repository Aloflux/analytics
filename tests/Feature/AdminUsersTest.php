<?php

namespace Tests\Feature;

use App\Models\AdminActivity;
use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Root Admin']);
        $this->admin->forceFill(['is_super_admin' => true])->save();
    }

    public function test_only_super_admins_can_manage_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.users.show', $this->admin))->assertForbidden();
        $this->actingAs($user)->post(route('admin.users.suspend', $this->admin))->assertForbidden();
    }

    public function test_index_lists_searches_and_filters_users(): void
    {
        User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
        User::factory()->create(['name' => 'Linus', 'email' => 'linus@example.com', 'suspended_at' => now()]);

        $this->actingAs($this->admin)->get(route('admin.users.index'))
            ->assertOk()->assertSee('grace@example.com')->assertSee('linus@example.com');

        $this->actingAs($this->admin)->get(route('admin.users.index', ['q' => 'grace']))
            ->assertSee('grace@example.com')->assertDontSee('linus@example.com');

        $this->actingAs($this->admin)->get(route('admin.users.index', ['filter' => 'suspended']))
            ->assertSee('linus@example.com')->assertDontSee('grace@example.com');
    }

    public function test_show_lists_the_users_sites_without_dashboard_links(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create(['domain' => 'owned.example.com']);
        Event::factory()->count(3)->create(['site_id' => $site->id]);

        $this->actingAs($this->admin)->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('owned.example.com')
            ->assertDontSee(route('sites.show', $site), false);
    }

    public function test_admin_creates_a_user_and_a_set_password_link_is_sent(): void
    {
        Notification::fake();

        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'New Person', 'email' => 'new@example.com', 'verified' => '1',
        ])->assertRedirect();

        $user = User::where('email', 'new@example.com')->sole();
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->isSuperAdmin());
        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertDatabaseHas('admin_activities', ['subject_id' => $user->id, 'action' => 'created', 'actor_id' => $this->admin->id]);
    }

    public function test_admin_updates_details_and_verification(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), [
            'name' => 'Renamed', 'email' => 'new@example.com', 'verified' => '0',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame('Renamed', $user->name);
        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame(1, AdminActivity::where('action', 'updated')->count());
    }

    public function test_suspended_user_is_signed_out_and_cannot_sign_in(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();

        $this->actingAs($this->admin)->post(route('admin.users.suspend', $user), ['reason' => 'Spam'])->assertRedirect();
        $this->assertTrue($user->fresh()->isSuspended());

        // An open session is ended on the next request.
        $this->actingAs($user->fresh())->get(route('sites.show', $site))->assertRedirect(route('login'));
        $this->assertGuest();

        // And signing in again is refused.
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->admin)->post(route('admin.users.unsuspend', $user));
        auth()->guard('web')->logout();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user->fresh());
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_admin_cannot_suspend_or_delete_self_or_other_super_admins(): void
    {
        $other = User::factory()->create();
        $other->forceFill(['is_super_admin' => true])->save();

        foreach ([$this->admin, $other] as $target) {
            $this->actingAs($this->admin)->post(route('admin.users.suspend', $target))->assertSessionHas('error');
            $this->actingAs($this->admin)->delete(route('admin.users.destroy', $target), ['confirm_email' => $target->email])->assertSessionHas('error');
            $this->assertFalse($target->fresh()->isSuspended());
        }

        $this->assertDatabaseCount('users', 2);
    }

    public function test_deleting_a_user_requires_typing_the_email_and_removes_their_data(): void
    {
        $user = User::factory()->create(['email' => 'bye@example.com']);
        $site = Site::factory()->for($user)->create();
        Event::factory()->count(2)->create(['site_id' => $site->id]);

        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $user), ['confirm_email' => 'wrong@example.com'])
            ->assertSessionHasErrorsIn('userDeletion', 'confirm_email');
        $this->assertModelExists($user);

        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $user), ['confirm_email' => 'bye@example.com'])
            ->assertRedirect(route('admin.users.index'));

        $this->assertModelMissing($user);
        $this->assertModelMissing($site);
        $this->assertSame(0, Event::count());
        $this->assertDatabaseHas('admin_activities', ['subject_email' => 'bye@example.com', 'action' => 'deleted', 'subject_id' => null]);
    }

    public function test_deleting_collected_data_keeps_account_and_sites(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.com']);
        $sites = Site::factory()->for($user)->count(2)->create();
        foreach ($sites as $site) {
            Event::factory()->count(2)->create(['site_id' => $site->id]);
        }
        $untouched = Site::factory()->create();
        Event::factory()->create(['site_id' => $untouched->id]);

        $this->actingAs($this->admin)->delete(route('admin.users.purge', $user), ['confirm_email' => 'nope@example.com'])
            ->assertSessionHasErrorsIn('dataDeletion', 'confirm_email');
        $this->assertSame(5, Event::count());

        $this->actingAs($this->admin)->delete(route('admin.users.purge', $user), ['confirm_email' => 'reset@example.com'])
            ->assertRedirect();

        $this->assertModelExists($user);
        $this->assertSame(2, $user->sites()->count());
        $this->assertSame(1, Event::count());
        $this->assertDatabaseHas('admin_activities', ['subject_id' => $user->id, 'action' => 'purged_data']);
    }

    public function test_user_page_has_no_site_actions(): void
    {
        $user = User::factory()->create();
        Site::factory()->for($user)->create(['domain' => 'readonly.example.com']);

        $this->actingAs($this->admin)->get(route('admin.users.show', $user))
            ->assertOk()
            ->assertSee('readonly.example.com')
            ->assertDontSee('Delete site')
            ->assertDontSee('Clear data');
    }

    public function test_activity_log_lists_and_filters_entries(): void
    {
        $a = User::factory()->create(['email' => 'a@example.com']);
        $b = User::factory()->create(['email' => 'b@example.com']);
        AdminActivity::record($this->admin, $a, 'suspended', 'Suspended the account');
        AdminActivity::record($this->admin, $b, 'exported', 'Exported account data');

        $this->actingAs($this->admin)->get(route('admin.activity'))
            ->assertOk()->assertSee('a@example.com')->assertSee('b@example.com');

        $this->actingAs($this->admin)->get(route('admin.activity', ['action' => 'suspended']))
            ->assertSee('a@example.com')->assertDontSee('b@example.com');

        $this->actingAs(User::factory()->create())->get(route('admin.activity'))->assertForbidden();
    }

    public function test_export_downloads_account_data_as_json(): void
    {
        $user = User::factory()->create(['email' => 'data@example.com']);
        Site::factory()->for($user)->create(['domain' => 'export.example.com']);

        $response = $this->actingAs($this->admin)->get(route('admin.users.export', $user))->assertOk();

        $json = json_decode($response->streamedContent(), true);
        $this->assertSame('data@example.com', $json['account']['email']);
        $this->assertSame('export.example.com', $json['sites'][0]['site']['domain']);
        $this->assertArrayNotHasKey('password', $json['account']);
    }
}
