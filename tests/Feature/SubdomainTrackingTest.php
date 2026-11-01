<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubdomainTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function hit(string $host, string $path = '/', array $extra = []): void
    {
        $this->withHeaders(['Origin' => "https://{$host}"])
            ->postJson('/api/collect', ['domain' => $host, 'pathname' => $path, ...$extra])
            ->assertNoContent();
    }

    public function test_a_subdomain_can_be_added_as_its_own_site(): void
    {
        $this->actingAs(User::factory()->create())->post('/sites', [
            'name' => 'Blog',
            'domain' => 'https://Blog.Example.com/posts?x=1',
            'timezone' => 'UTC',
        ])->assertRedirect();

        $this->assertDatabaseHas('sites', ['domain' => 'blog.example.com', 'subdomain_mode' => 'none']);
    }

    public function test_www_duplicate_is_a_validation_error_not_a_crash(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $this->actingAs(User::factory()->create())->post('/sites', [
            'name' => 'Dup', 'domain' => 'www.example.com', 'timezone' => 'UTC',
        ])->assertSessionHasErrors('domain');
    }

    public function test_invalid_domains_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())->post('/sites', [
            'name' => 'Bad', 'domain' => 'not a domain', 'timezone' => 'UTC',
        ])->assertSessionHasErrors('domain');
    }

    public function test_subdomain_site_is_separate_when_parent_has_not_opted_in(): void
    {
        $parent = Site::factory()->create(['domain' => 'example.com']);
        $blog = Site::factory()->create(['domain' => 'blog.example.com', 'user_id' => $parent->user_id]);

        $this->hit('blog.example.com', '/post', ['referrer' => 'https://example.com/']);

        $event = Event::sole();
        $this->assertSame($blog->id, $event->site_id);
        $this->assertSame('example.com', $event->referrer_domain, 'parent is an external referrer for a separate site');
    }

    public function test_unregistered_subdomain_is_ignored_when_parent_has_not_opted_in(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        // Even when the page reuses the parent's snippet (data-site=example.com).
        $this->withHeaders(['Origin' => 'https://shop.example.com'])
            ->postJson('/api/collect', ['domain' => 'example.com', 'pathname' => '/'])
            ->assertNoContent();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_all_mode_counts_every_subdomain_in_the_parent(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'subdomain_mode' => 'all']);

        $this->hit('shop.example.com', '/cart', ['referrer' => 'https://blog.example.com/post']);

        $event = Event::sole();
        $this->assertSame($site->id, $event->site_id);
        $this->assertSame('shop.example.com', $event->hostname);
        $this->assertNull($event->referrer_domain, 'sibling subdomain is internal navigation');
    }

    public function test_selected_mode_only_counts_the_chosen_subdomains(): void
    {
        $site = Site::factory()->create([
            'domain' => 'example.com',
            'subdomain_mode' => 'selected',
            'included_subdomains' => ['shop.example.com'],
        ]);

        $this->hit('shop.example.com');
        $this->hit('blog.example.com');

        $this->assertSame(['shop.example.com'], Event::where('site_id', $site->id)->pluck('hostname')->all());
    }

    public function test_opted_in_subdomain_site_counts_in_both_sites(): void
    {
        $parent = Site::factory()->create(['domain' => 'example.com', 'subdomain_mode' => 'all']);
        $blog = Site::factory()->create(['domain' => 'blog.example.com', 'user_id' => $parent->user_id]);

        $this->hit('blog.example.com');

        $this->assertEqualsCanonicalizing([$parent->id, $blog->id], Event::pluck('site_id')->all());
    }

    public function test_settings_save_selected_subdomains(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);
        Site::factory()->create(['domain' => 'blog.example.com', 'user_id' => $site->user_id]);

        $this->actingAs($site->user)->get(route('sites.edit', $site))
            ->assertOk()
            ->assertSee('blog.example.com');

        $this->actingAs($site->user)->put(route('sites.update', $site), [
            'name' => $site->name,
            'timezone' => 'UTC',
            'subdomain_mode' => 'selected',
            'included_subdomains' => ['blog.example.com'],
            'included_subdomains_extra' => 'shop, https://docs.example.com/',
        ])->assertRedirect();

        $this->assertSame(
            ['blog.example.com', 'docs.example.com', 'shop.example.com'],
            $site->fresh()->included_subdomains,
        );
    }

    public function test_selected_mode_requires_a_subdomain_of_this_domain(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->actingAs($site->user)->put(route('sites.update', $site), [
            'name' => $site->name, 'timezone' => 'UTC', 'subdomain_mode' => 'selected',
        ])->assertSessionHasErrors('included_subdomains');

        $this->actingAs($site->user)->put(route('sites.update', $site), [
            'name' => $site->name, 'timezone' => 'UTC', 'subdomain_mode' => 'selected',
            'included_subdomains_extra' => 'other.org',
        ])->assertSessionHasErrors('included_subdomains');
    }

    public function test_changing_the_mode_takes_effect_immediately(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->hit('example.com');
        $this->hit('shop.example.com', '/a');
        $this->assertDatabaseCount('events', 1);

        $this->actingAs($site->user)->put(route('sites.update', $site), [
            'name' => $site->name, 'timezone' => 'UTC', 'subdomain_mode' => 'all',
        ])->assertRedirect();

        $this->hit('shop.example.com', '/b');
        $this->assertDatabaseCount('events', 2);
    }

    public function test_dashboard_shows_subdomain_breakdown(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'subdomain_mode' => 'all']);

        $this->hit('docs.example.com');

        $this->actingAs($site->user)->get(route('sites.show', $site))
            ->assertOk()
            ->assertSee('Subdomains')
            ->assertSee('docs.example.com');
    }
}
