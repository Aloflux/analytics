<?php

namespace Tests\Feature;

use App\Models\ErrorEvent;
use App\Models\ErrorGroup;
use App\Models\Event;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReleasesAndBreadcrumbsTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15';

    private function collect(string $path, array $payload, string $ip = '1.1.1.1')
    {
        return $this->withHeaders(['Origin' => 'https://example.com', 'User-Agent' => self::UA])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson($path, $payload);
    }

    private function reportError(array $overrides = [], string $ip = '1.1.1.1'): void
    {
        $this->collect('/api/collect/error', array_merge([
            'domain' => 'example.com', 'pathname' => '/checkout', 'type' => 'TypeError',
            'message' => 'x is undefined', 'source' => 'https://example.com/app.js',
        ], $overrides), $ip)->assertNoContent();
    }

    public function test_release_is_stored_on_pageviews_and_errors(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $this->collect('/api/collect', ['domain' => 'example.com', 'pathname' => '/', 'release' => '  1.4.2 '])->assertNoContent();
        $this->reportError(['release' => '1.4.2']);

        $this->assertSame('1.4.2', Event::sole()->release);
        $this->assertSame('1.4.2', ErrorEvent::sole()->release);
        $group = ErrorGroup::sole();
        $this->assertSame('1.4.2', $group->first_release);
        $this->assertSame('1.4.2', $group->last_release);
    }

    public function test_a_resolved_issue_records_the_release_it_regressed_in(): void
    {
        Site::factory()->create(['domain' => 'example.com']);
        $this->reportError(['release' => '1.0.0']);
        ErrorGroup::sole()->update(['status' => 'resolved', 'resolved_at' => now()]);

        $this->reportError(['release' => '1.1.0'], '2.2.2.2');

        $group = ErrorGroup::sole();
        $this->assertSame('unresolved', $group->status);
        $this->assertSame('1.0.0', $group->first_release);
        $this->assertSame('1.1.0', $group->last_release);
        $this->assertSame('1.1.0', $group->regressed_release);
        $this->assertNotNull($group->regressed_at);
    }

    public function test_breadcrumbs_are_cleaned_and_capped(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $crumbs = [];
        for ($i = 0; $i < 40; $i++) {
            $crumbs[] = ['t' => 1000 + $i, 'c' => 'click', 'm' => "button#b{$i}", 'l' => 'info'];
        }
        $crumbs[] = ['t' => 2000, 'c' => 'fetch', 'm' => 'GET https://api.example.com/users?token=secret → 500', 'l' => 'error', 'd' => ['ms' => 120]];
        $crumbs[] = ['t' => 2001, 'c' => 'keylogger', 'm' => 'nope'];
        $crumbs[] = 'garbage';
        $crumbs[] = ['t' => 2002, 'c' => 'console', 'm' => str_repeat('a', 1000), 'l' => 'weird'];

        $this->reportError(['breadcrumbs' => $crumbs]);

        $stored = ErrorEvent::sole()->breadcrumbs;
        $this->assertLessThanOrEqual(30, count($stored));
        $this->assertNotContains('keylogger', array_column($stored, 'c'));

        $fetch = collect($stored)->firstWhere('c', 'fetch');
        $this->assertSame('GET https://api.example.com/users → 500', $fetch['m']);
        $this->assertSame(120, $fetch['ms']);
        $this->assertSame('error', $fetch['l']);

        $console = collect($stored)->firstWhere('c', 'console');
        $this->assertSame(300, mb_strlen($console['m']));
        $this->assertSame('info', $console['l']);
    }

    public function test_issue_page_shows_breadcrumbs_and_releases(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        $this->reportError([
            'release' => '2.0.0',
            'breadcrumbs' => [
                ['t' => 1000, 'c' => 'click', 'm' => 'button#pay "Pay now"'],
                ['t' => 3500, 'c' => 'error', 'm' => 'TypeError: x is undefined', 'l' => 'error'],
            ],
        ]);

        $this->actingAs($site->user)
            ->get(route('sites.errors.show', [$site, ErrorGroup::sole()]))
            ->assertOk()
            ->assertSee('Breadcrumbs')
            ->assertSee('button#pay')
            ->assertSee('-2.5s')
            ->assertSee('First seen in');
    }

    public function test_errors_page_shows_crash_free_sessions_per_release(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3', '4.4.4.4'] as $ip) {
            $this->collect('/api/collect', ['domain' => 'example.com', 'pathname' => '/', 'release' => '3.0.0'], $ip);
        }
        $this->reportError(['release' => '3.0.0'], '1.1.1.1');

        $this->actingAs($site->user)
            ->get(route('sites.errors', $site))
            ->assertOk()
            ->assertSee('Release health')
            ->assertSee('3.0.0')
            ->assertSee('75%');

        $this->actingAs($site->user)
            ->get(route('sites.errors', [$site, 'release' => '3.0.0']))
            ->assertOk()
            ->assertSee('Showing release')
            ->assertSee('x is undefined');

        $this->actingAs($site->user)
            ->get(route('sites.errors', [$site, 'release' => '9.9.9']))
            ->assertOk()
            ->assertDontSee('x is undefined');
    }
}
