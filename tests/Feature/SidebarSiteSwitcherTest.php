<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarSiteSwitcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_switcher_lists_accessible_sites_and_keeps_the_current_section(): void
    {
        $user = User::factory()->create();
        $current = Site::factory()->for($user)->create(['name' => 'Alpha Shop']);
        $other = Site::factory()->for($user)->create(['name' => 'Beta Blog']);
        $shared = Site::factory()->create(['name' => 'Gamma Docs']);
        $shared->members()->create(['user_id' => $user->id, 'role' => 'viewer']);
        $stranger = Site::factory()->create(['name' => 'Someone Else']);

        $this->actingAs($user)->get(route('sites.errors', $current))
            ->assertOk()
            ->assertSee('Beta Blog')
            ->assertSee('Gamma Docs')
            ->assertDontSee('Someone Else')
            // Picking another site from the switcher opens the same section there.
            ->assertSee(route('sites.errors', $other), false)
            ->assertSee(route('sites.errors', $shared), false)
            // The selected site's sections are in the sidebar.
            ->assertSee(route('sites.vitals', $current), false)
            ->assertSee(route('sites.members', $current), false);
    }

    public function test_settings_switch_falls_back_to_dashboard_for_viewers(): void
    {
        $user = User::factory()->create();
        $own = Site::factory()->for($user)->create();
        $shared = Site::factory()->create();
        $shared->members()->create(['user_id' => $user->id, 'role' => 'viewer']);

        $this->actingAs($user)->get(route('sites.edit', $own))
            ->assertOk()
            ->assertDontSee(route('sites.edit', $shared), false)
            ->assertSee(route('sites.show', $shared), false);
    }

    public function test_last_opened_site_stays_selected_on_other_pages(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->for($user)->create();

        $this->actingAs($user)->get(route('sites.index'))
            ->assertOk()
            ->assertSee('Select a site')
            ->assertDontSee(route('sites.vitals', $site), false);

        $this->actingAs($user)->get(route('sites.show', $site))->assertOk();

        $this->actingAs($user)->get(route('sites.index'))
            ->assertOk()
            ->assertDontSee('Select a site')
            ->assertSee(route('sites.vitals', $site), false);
    }

    public function test_remembered_site_is_dropped_once_access_is_lost(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create();
        $member = $site->members()->create(['user_id' => $user->id, 'role' => 'viewer']);

        $this->actingAs($user)->get(route('sites.show', $site))->assertOk();
        $member->delete();

        $this->actingAs($user)->get(route('sites.index'))
            ->assertOk()
            ->assertDontSee(route('sites.vitals', $site), false);
    }
}
