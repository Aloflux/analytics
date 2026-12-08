<?php

namespace Tests\Feature;

use App\Models\ErrorEvent;
use App\Models\ErrorGroup;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function report(array $overrides = [], string $ip = '1.1.1.1'): void
    {
        $this->withHeaders(['Origin' => 'https://example.com', 'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15'])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/collect/error', array_merge([
                'domain' => 'example.com',
                'pathname' => '/checkout',
                'type' => 'TypeError',
                'message' => "Cannot read properties of undefined (reading 'id') at item 42",
                'source' => 'https://example.com/app.js?v=123',
                'line' => 10,
                'column' => 5,
                'stack' => "TypeError: boom\n    at checkout (app.js:10:5)",
            ], $overrides))
            ->assertNoContent();
    }

    public function test_errors_are_recorded_and_grouped(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->report();
        $this->report(['message' => "Cannot read properties of undefined (reading 'id') at item 43", 'source' => 'https://example.com/app.js?v=456'], '2.2.2.2');
        $this->report(['type' => 'ReferenceError', 'message' => 'foo is not defined']);

        $this->assertSame(2, ErrorGroup::count());
        $group = ErrorGroup::where('type', 'TypeError')->sole();
        $this->assertSame($site->id, $group->site_id);
        $this->assertSame(2, $group->occurrences);
        $this->assertSame('unresolved', $group->status);
        $this->assertSame(3, ErrorEvent::count());

        $event = ErrorEvent::where('error_group_id', $group->id)->first();
        $this->assertSame('/checkout', $event->pathname);
        $this->assertSame(10, $event->line);
        $this->assertStringContainsString('checkout (app.js:10:5)', $event->stack);
    }

    public function test_errors_for_unknown_or_disabled_sites_are_ignored(): void
    {
        $this->report();
        $this->assertDatabaseCount('error_events', 0);

        Site::factory()->create(['domain' => 'example.com', 'error_tracking_enabled' => false]);
        $this->report();
        $this->assertDatabaseCount('error_events', 0);
    }

    public function test_resolved_issue_reopens_when_the_error_recurs(): void
    {
        Site::factory()->create(['domain' => 'example.com']);
        $this->report();

        $group = ErrorGroup::sole();
        $group->update(['status' => 'resolved', 'resolved_at' => now()]);

        $this->report([], '9.9.9.9');

        $this->assertSame('unresolved', $group->fresh()->status);
        $this->assertNull($group->fresh()->resolved_at);
    }

    public function test_ignored_issue_stays_ignored(): void
    {
        Site::factory()->create(['domain' => 'example.com']);
        $this->report();
        ErrorGroup::sole()->update(['status' => 'ignored']);

        $this->report([], '9.9.9.9');

        $this->assertSame('ignored', ErrorGroup::sole()->status);
        $this->assertSame(2, ErrorGroup::sole()->occurrences);
    }

    public function test_message_is_required(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $this->withHeaders(['Origin' => 'https://example.com'])
            ->postJson('/api/collect/error', ['domain' => 'example.com', 'pathname' => '/'])
            ->assertUnprocessable();
    }

    public function test_owner_can_view_and_resolve_issues(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $this->report();
        $group = ErrorGroup::sole();

        $this->actingAs($site->user)->get(route('sites.errors', $site))
            ->assertOk()
            ->assertSee('TypeError')
            ->assertSee('Crash-free sessions');

        $this->actingAs($site->user)->get(route('sites.errors.show', [$site, $group]))
            ->assertOk()
            ->assertSee('checkout (app.js:10:5)')
            ->assertSee('Resolve');

        $this->actingAs($site->user)->patch(route('sites.errors.update', [$site, $group]), ['status' => 'resolved'])
            ->assertRedirect();

        $this->assertSame('resolved', $group->fresh()->status);
    }

    public function test_other_users_cannot_see_issues(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $this->report();

        $this->actingAs(User::factory()->create())->get(route('sites.errors', $site))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('sites.errors.show', [$site, ErrorGroup::sole()]))->assertForbidden();
    }

    public function test_issue_must_belong_to_the_site(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $this->report();
        $other = Site::factory()->create(['user_id' => $site->user_id]);

        $this->actingAs($site->user)->get(route('sites.errors.show', [$other, ErrorGroup::sole()]))->assertNotFound();
    }
}
