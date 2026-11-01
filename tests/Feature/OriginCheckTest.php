<?php

namespace Tests\Feature;

use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OriginCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_copied_snippet_on_another_domain_is_ignored(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $this->withHeaders(['Origin' => 'https://copycat.net'])
            ->postJson('/api/collect', ['domain' => 'example.com', 'pathname' => '/'])
            ->assertNoContent();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_origin_wins_over_payload_hostname(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->withHeaders(['Origin' => 'https://www.example.com'])
            ->postJson('/api/collect', ['domain' => 'example.com', 'hostname' => 'evil.test', 'pathname' => '/'])
            ->assertNoContent();

        $this->assertDatabaseHas('events', ['site_id' => $site->id, 'hostname' => 'example.com']);
    }

    public function test_null_origin_is_rejected(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $this->withHeaders(['Origin' => 'null'])
            ->postJson('/api/collect', ['domain' => 'example.com', 'pathname' => '/'])
            ->assertNoContent();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_strict_mode_drops_requests_without_origin(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        config(['analytics.strict_origin' => true]);
        $this->postJson('/api/collect', ['domain' => 'example.com', 'pathname' => '/'])->assertNoContent();
        $this->assertDatabaseCount('events', 0);

        config(['analytics.strict_origin' => false]);
        $this->postJson('/api/collect', ['domain' => 'example.com', 'pathname' => '/'])->assertNoContent();
        $this->assertDatabaseCount('events', 1);
    }
}
