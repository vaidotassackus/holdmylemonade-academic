<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DashboardPremiumOfferTest extends TestCase
{
    use RefreshDatabase;

    public function test_offer_is_only_eligible_until_it_has_been_shown_once_to_the_family(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 300]);
        $this->travelTo(now()->startOfDay());

        $family = Family::query()->create(['name' => 'Active Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
            'onboarding_completed_at' => now()->subDays(20),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        foreach ([20, 12, 8, 4, 1] as $daysAgo) {
            Goal::query()->create([
                'family_id' => $family->id,
                'child_id' => $kid->id,
                'title' => "Completed {$daysAgo} days ago",
                'target_lemo' => 1,
                'status' => Goal::STATUS_COMPLETED,
                'created_by' => $parent->id,
                'completed_at' => now()->subDays($daysAgo),
            ]);
        }

        $this->actingAs($parent)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('premium_upsell.eligible', true);

        $this->post('/dashboard/premium-offer/shown')
            ->assertNoContent();

        $shownAt = $family->fresh()->dashboard_premium_offer_shown_at;
        $this->assertNotNull($shownAt);

        $this->travel(5)->minutes();

        $this->post('/dashboard/premium-offer/shown')
            ->assertNoContent();

        $this->assertTrue($family->fresh()->dashboard_premium_offer_shown_at->equalTo($shownAt));

        $this->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('premium_upsell.eligible', false);
    }

    public function test_kid_cannot_mark_the_parent_offer_as_shown(): void
    {
        $family = Family::query()->create(['name' => 'Family']);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $this->actingAs($kid)
            ->post('/dashboard/premium-offer/shown')
            ->assertRedirect();

        $this->assertNull($family->fresh()->dashboard_premium_offer_shown_at);
    }
}
