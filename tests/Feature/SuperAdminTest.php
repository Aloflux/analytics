<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\SystemException;
use App\Models\User;
use App\Services\Monitoring\ExceptionRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_a_super_admin(): void
    {
        $this->artisan('create:super-admin', ['--name' => 'Ada', '--email' => 'Ada@Example.com', '--password' => 'correct-horse-9'])
            ->assertSuccessful();

        $user = User::where('email', 'ada@example.com')->sole();
        $this->assertTrue($user->isSuperAdmin());
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('correct-horse-9', $user->password));
    }

    public function test_command_promotes_and_revokes_an_existing_user(): void
    {
        $user = User::factory()->create(['email' => 'grace@example.com']);

        $this->artisan('create:super-admin', ['--email' => 'grace@example.com', '--no-interaction' => true])->assertSuccessful();
        $this->assertTrue($user->fresh()->isSuperAdmin());

        $this->artisan('create:super-admin', ['--email' => 'grace@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()->isSuperAdmin());
    }

    public function test_command_rejects_short_passwords(): void
    {
        $this->artisan('create:super-admin', ['--name' => 'Ada', '--email' => 'ada@example.com', '--password' => 'short'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_flag_cannot_be_mass_assigned_from_profile_update(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), ['name' => 'X', 'email' => $user->email, 'is_super_admin' => 1]);

        $this->assertFalse($user->fresh()->isSuperAdmin());
    }

    public function test_only_super_admins_can_open_the_system_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('system'))->assertForbidden();

        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        $this->actingAs($admin)->get(route('system'))
            ->assertOk()
            ->assertSee('Application exceptions')
            ->assertSee('Database');
    }

    public function test_super_admin_cannot_open_other_users_sites(): void
    {
        $site = Site::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        $this->actingAs($admin)->get(route('sites.show', $site))->assertForbidden();
        $this->actingAs($admin)->get(route('sites.edit', $site))->assertForbidden();
        $this->actingAs($admin)->get(route('sites.errors', $site))->assertForbidden();
    }

    public function test_exceptions_are_recorded_and_grouped(): void
    {
        $recorder = app(ExceptionRecorder::class);
        $make = fn () => new RuntimeException('Payment gateway timed out');

        $recorder->record($make());
        $recorder->record($make());

        $exception = SystemException::sole();
        $this->assertSame(RuntimeException::class, $exception->class);
        $this->assertSame(2, $exception->occurrences);
        $this->assertSame('unresolved', $exception->status);

        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        $this->actingAs($admin)->get(route('system.exceptions.show', $exception))->assertOk()->assertSee('Payment gateway timed out');
        $this->actingAs($admin)->patch(route('system.exceptions.update', $exception), ['status' => 'resolved']);
        $this->assertSame('resolved', $exception->fresh()->status);

        $recorder->record($make());
        $this->assertSame('unresolved', $exception->fresh()->status);
    }

    public function test_metrics_endpoint_requires_token(): void
    {
        $this->get('/metrics')->assertNotFound();

        config(['analytics.metrics_token' => 'secret-token']);
        Site::factory()->create(['domain' => 'example.com', 'uptime_status' => 'up']);

        $this->get('/metrics')->assertUnauthorized();
        $this->withToken('wrong')->get('/metrics')->assertUnauthorized();

        $this->withToken('secret-token')->get('/metrics')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; version=0.0.4; charset=utf-8')
            ->assertSee('analytics_site_up{site="example.com"} 1', false)
            ->assertSee('analytics_pageviews_today{site="example.com"} 0', false);
    }

    public function test_command_stops_cleanly_when_migration_is_missing(): void
    {
        \Illuminate\Support\Facades\Schema::table('users', fn ($table) => $table->dropColumn('is_super_admin'));

        $this->artisan('create:super-admin', ['--name' => 'Ada', '--email' => 'ada@example.com', '--password' => 'secret-password-1'])
            ->expectsOutputToContain('php artisan migrate')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'ada@example.com']);
    }
}
