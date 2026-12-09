<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\WebVital;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebVitalsTest extends TestCase
{
    use RefreshDatabase;

    private function send(array $metrics, array $extra = [], string $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36')
    {
        return $this->withHeaders(['Origin' => 'https://example.com', 'User-Agent' => $ua])
            ->postJson('/api/collect/vitals', ['domain' => 'example.com', 'pathname' => '/pricing', 'metrics' => $metrics, ...$extra]);
    }

    public function test_vitals_are_stored_with_ratings(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        $this->send(['LCP' => 1800, 'INP' => 350, 'CLS' => 0.31, 'TTFB' => 120, 'FCP' => 900], ['release' => 'v7'])->assertNoContent();

        $rows = WebVital::all()->keyBy('metric');
        $this->assertCount(5, $rows);
        $this->assertSame('good', $rows['LCP']->rating);
        $this->assertSame('needs-improvement', $rows['INP']->rating);
        $this->assertSame('poor', $rows['CLS']->rating);
        $this->assertSame('/pricing', $rows['LCP']->pathname);
        $this->assertSame('desktop', $rows['LCP']->device_type);
        $this->assertSame('v7', $rows['LCP']->release);
        $this->assertSame($site->id, $rows['LCP']->site_id);
    }

    public function test_unknown_and_implausible_metrics_are_dropped(): void
    {
        Site::factory()->create(['domain' => 'example.com']);

        $this->send(['LCP' => -5, 'INP' => 'fast', 'FID' => 10, 'CLS' => 0.05, 'TTFB' => 999999999])->assertNoContent();

        $this->assertSame(['CLS'], WebVital::pluck('metric')->all());
    }

    public function test_bots_and_unknown_sites_are_ignored(): void
    {
        $this->send(['LCP' => 1000])->assertNoContent();
        Site::factory()->create(['domain' => 'example.com']);
        $this->send(['LCP' => 1000], [], 'Googlebot/2.1 (+http://www.google.com/bot.html)')->assertNoContent();

        $this->assertDatabaseCount('web_vitals', 0);
    }

    public function test_page_shows_p75_and_pages(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com']);

        foreach ([1000, 2000, 3000, 5000] as $lcp) {
            $this->send(['LCP' => $lcp, 'CLS' => 0.01]);
        }

        // p75 of 1000, 2000, 3000, 5000 is the 3rd value: 3000 ms.
        $this->actingAs($site->user)
            ->get(route('sites.vitals', $site))
            ->assertOk()
            ->assertSee('3.00 s')
            ->assertSee('Needs improvement')
            ->assertSee('/pricing');

        $this->actingAs($site->user)
            ->get(route('sites.vitals', [$site, 'device' => 'mobile']))
            ->assertOk()
            ->assertSee('No page speed data in this range');

        $this->actingAs($site->user)->get(route('sites.show', $site))->assertOk()->assertSee('LCP 3.00 s at p75');
    }

    public function test_other_users_cannot_see_vitals(): void
    {
        $site = Site::factory()->create();
        $other = Site::factory()->create()->user;

        $this->actingAs($other)->get(route('sites.vitals', $site))->assertForbidden();
    }
}
