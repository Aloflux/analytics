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

    public function test_a_subdomain_can_be_added_as_its_own_site(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/sites', [
            'name' => 'Blog',
            'domain' => 'https://Blog.Example.com/posts?x=1',
            'timezone' => 'UTC',
        ])->assertRedirect();

        $this->assertDatabaseHas('sites', ['domain' => 'blog.example.com', 'include_subdomains' => false]);
    }

    public function test_www_duplicate_is_a_validation_error_not_a_crash(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $this->actingAs(User::factory()->create())->post('/sites', [
            'name' => 'Dup',
            'domain' => 'www.example.com',
            'timezone' => 'UTC',
        ])->assertSessionHasErrors('domain');
    }

    public function test_invalid_domains_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())->post('/sites', [
            'name' => 'Bad',
            'domain' => 'not a domain',
            'timezone' => 'UTC',
        ])->assertSessionHasErrors('domain');
    }

    public function test_subdomain_hits_roll_into_parent_when_enabled(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'include_subdomains' => true]);

        $this->postJson('/api/collect', [
            'domain' => 'shop.example.com',
            'hostname' => 'shop.example.com',
            'pathname' => '/cart',
            'referrer' => 'https://blog.example.com/post',
        ])->assertNoContent();

        $event = Event::sole();
        $this->assertSame($site->id, $event->site_id);
        $this->assertSame('shop.example.com', $event->hostname);
        $this->assertNull($event->referrer_domain, 'sibling subdomain is internal navigation');
    }

    public function test_subdomain_hits_are_ignored_when_parent_does_not_include_subdomains(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $this->postJson('/api/collect', ['domain' => 'shop.example.com', 'pathname' => '/'])->assertNoContent();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_a_dedicated_subdomain_site_wins_over_the_parent(): void
    {
        Site::factory()->create(['domain' => 'example.com', 'include_subdomains' => true]);
        $blog = Site::factory()->create(['domain' => 'blog.example.com']);

        $this->postJson('/api/collect', ['domain' => 'blog.example.com', 'pathname' => '/'])->assertNoContent();

        $this->assertSame($blog->id, Event::sole()->site_id);
    }

    public function test_enabling_subdomains_takes_effect_immediately(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->postJson('/api/collect', ['domain' => 'example.com', 'pathname' => '/'])->assertNoContent();
        $this->postJson('/api/collect', ['domain' => 'shop.example.com', 'pathname' => '/a'])->assertNoContent();
        $this->assertDatabaseCount('events', 1);

        $this->actingAs($site->user)->put("/sites/{$site->getRouteKey()}", [
            'name' => $site->name,
            'timezone' => 'UTC',
            'include_subdomains' => '1',
        ])->assertRedirect();

        $this->postJson('/api/collect', ['domain' => 'shop.example.com', 'pathname' => '/b'])->assertNoContent();
        $this->assertDatabaseCount('events', 2);
    }

    public function test_dashboard_shows_subdomain_breakdown(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'include_subdomains' => true]);

        $this->postJson('/api/collect', ['domain' => 'example.com', 'hostname' => 'docs.example.com', 'pathname' => '/'])->assertNoContent();

        $this->actingAs($site->user)
            ->get("/sites/{$site->getRouteKey()}")
            ->assertOk()
            ->assertSee('Subdomains')
            ->assertSee('docs.example.com');
    }
}
