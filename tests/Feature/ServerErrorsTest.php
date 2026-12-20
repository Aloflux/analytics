<?php

namespace Tests\Feature;

use App\Models\ErrorEvent;
use App\Models\ErrorGroup;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerErrorsTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'Illuminate\Database\QueryException',
            'message' => 'SQLSTATE[42S22]: Column not found: 1054 Unknown column \'total\' in order 17',
            'file' => '/var/www/app/Http/Controllers/OrderController.php',
            'line' => 88,
            'stack' => "#0 /var/www/vendor/laravel/framework/src/Illuminate/Database/Connection.php(745): ...\n#1 {main}",
            'url' => 'https://example.com/checkout/17?token=secret',
            'method' => 'post',
            'ip' => '203.0.113.9',
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15',
            'release' => '1.4.2',
            'environment' => 'production',
        ], $overrides);
    }

    public function test_server_exception_is_recorded_as_a_server_issue(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $key = $site->regenerateServerKey();

        $this->withToken($key)->postJson('/api/collect/server-error', $this->payload())->assertStatus(202);
        $this->withToken($key)->postJson('/api/collect/server-error', $this->payload(['message' => 'SQLSTATE[42S22]: Column not found: 1054 Unknown column \'total\' in order 18']))->assertStatus(202);

        $group = ErrorGroup::sole();
        $this->assertSame('server', $group->origin);
        $this->assertSame('Illuminate\Database\QueryException', $group->type);
        $this->assertSame('/var/www/app/Http/Controllers/OrderController.php', $group->source);
        $this->assertSame(2, $group->occurrences);
        $this->assertSame('1.4.2', $group->first_release);

        $event = ErrorEvent::first();
        $this->assertSame('POST', $event->request_method);
        $this->assertSame('production', $event->environment);
        $this->assertSame('example.com', $event->hostname);
        $this->assertStringNotContainsString('token', $event->pathname);
        $this->assertSame(88, $event->line);
        $this->assertStringContainsString('Connection.php(745)', $event->stack);
        $this->assertSame('Safari', $event->browser);
    }

    public function test_a_server_issue_does_not_merge_with_a_browser_issue(): void
    {
        $this->assertNotSame(
            ErrorGroup::fingerprint('Error', 'boom', 'app.js'),
            ErrorGroup::fingerprint('Error', 'boom', 'app.js', ErrorGroup::SERVER),
        );
    }

    public function test_keyless_reports_are_routed_by_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->postJson('/api/collect/server-error', $this->payload(['domain' => 'example.com']))->assertStatus(202);
        // The host of the URL is enough on its own.
        $this->postJson('/api/collect/server-error', $this->payload(['type' => 'ErrorException']))->assertStatus(202);

        $this->assertSame(2, ErrorGroup::where('site_id', $site->id)->where('origin', 'server')->count());

        $this->postJson('/api/collect/server-error', $this->payload(['domain' => 'unknown.test', 'url' => 'https://unknown.test/x']))->assertNotFound();
        $this->postJson('/api/collect/server-error', $this->payload(['url' => null]))->assertNotFound();
    }

    public function test_a_site_that_requires_a_key_refuses_keyless_and_wrong_keys(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $other = Site::factory()->create(['domain' => 'other.com']);
        $key = $site->regenerateServerKey();
        $otherKey = $other->regenerateServerKey();

        $this->postJson('/api/collect/server-error', $this->payload())->assertNotFound();
        $this->withToken('srv_'.$site->id.'_'.str_repeat('a', 40))->postJson('/api/collect/server-error', $this->payload())->assertUnauthorized();
        // Another site's secret with this site's id.
        $this->withToken('srv_'.$site->id.'_'.substr($otherKey, -40))->postJson('/api/collect/server-error', $this->payload())->assertUnauthorized();

        $this->assertDatabaseCount('error_groups', 0);

        $this->withToken($key)->postJson('/api/collect/server-error', $this->payload())->assertStatus(202);

        $site->forceFill(['server_key' => null])->saveQuietly();
        $this->withToken($key)->postJson('/api/collect/server-error', $this->payload())->assertUnauthorized();
        $this->withoutToken()->postJson('/api/collect/server-error', $this->payload())->assertStatus(202);
    }

    public function test_nothing_is_stored_when_error_tracking_is_off(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'error_tracking_enabled' => false]);
        $key = $site->regenerateServerKey();

        $this->withToken($key)->postJson('/api/collect/server-error', $this->payload())->assertNoContent();
        $this->assertDatabaseCount('error_groups', 0);
    }

    public function test_owner_can_create_rotate_and_revoke_the_key_and_see_the_issue(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->actingAs($site->user)->get(route('sites.edit', $site))->assertOk()->assertSee('Require a key')->assertSee('Laravel setup')->assertDontSee('Rotate key');

        $this->actingAs($site->user)->post(route('sites.server-key.store', $site))->assertRedirect();
        $first = $site->fresh()->server_key;
        $this->assertMatchesRegularExpression('/^srv_\d+_[A-Za-z0-9]{40}$/', $first);
        $this->assertNotSame($first, $site->fresh()->getRawOriginal('server_key'), 'key is stored encrypted');

        $this->actingAs($site->user)->get(route('sites.edit', $site))->assertOk()->assertSee('Rotate key');

        $this->actingAs($site->user)->post(route('sites.server-key.store', $site));
        $this->assertNotSame($first, $site->fresh()->server_key);

        $this->withToken($site->fresh()->server_key)->postJson('/api/collect/server-error', $this->payload())->assertStatus(202);
        $group = ErrorGroup::sole();

        $this->actingAs($site->user)->get(route('sites.errors', $site))->assertOk()->assertSee('Server');
        $this->actingAs($site->user)->get(route('sites.errors.show', [$site, $group]))->assertOk()
            ->assertSee('OrderController.php:88')
            ->assertSee('POST /checkout/17')
            ->assertSee('production')
            ->assertSee('Connection.php(745)');

        $this->actingAs($site->user)->delete(route('sites.server-key.destroy', $site))->assertRedirect();
        $this->assertNull($site->fresh()->server_key);
    }

    public function test_viewers_cannot_manage_the_key_and_it_is_hidden_from_arrays(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $site->regenerateServerKey();

        $this->assertArrayNotHasKey('server_key', $site->fresh()->toArray());

        $stranger = \App\Models\User::factory()->create();
        $this->actingAs($stranger)->post(route('sites.server-key.store', $site))->assertForbidden();
    }

    public function test_the_error_can_be_copied_as_text(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $this->postJson('/api/collect/server-error', $this->payload())->assertStatus(202);
        $group = ErrorGroup::sole();

        $response = $this->actingAs($site->user)->get(route('sites.errors.show', [$site, $group]))->assertOk()->assertSee('Copy error');

        $text = $response->viewData('copyText');
        $this->assertStringStartsWith("Illuminate\\Database\\QueryException: SQLSTATE[42S22]", $text);
        $this->assertStringContainsString('/var/www/app/Http/Controllers/OrderController.php:88', $text);
        $this->assertStringContainsString('POST example.com/checkout/17', $text);
        $this->assertStringContainsString('Environment: production', $text);
        $this->assertStringContainsString("Stack trace:\n#0 /var/www/vendor", $text);
        $this->assertStringContainsString(route('sites.errors.show', [$site, $group]), $text);
        $this->assertStringNotContainsString('token=secret', $text);
    }
}
