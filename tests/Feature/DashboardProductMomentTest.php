<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\Family;
use App\Models\Goal;
use App\Models\ProductMomentImpression;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DashboardProductMomentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);
    }

    public function test_near_reward_is_shown_once_per_audience_and_award(): void
    {
        [$family, $parent, $kid] = $this->familyUsers();

        $award = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Bike ride',
            'price_lemo' => 100,
            'created_by' => $parent->id,
        ]);
        app(WalletService::class)->credit($kid->id, 80, 'Test balance', $parent->id);

        $response = $this->actingAs($parent)->getJson('/dashboard/summary');
        $response->assertOk()
            ->assertJsonPath('product_moment.type', 'near_reward')
            ->assertJsonPath('product_moment.award_id', $award->id)
            ->assertJsonPath('product_moment.remaining_lemo', 20)
            ->assertJsonPath('product_moment.progress', 80);

        $moment = $response->json('product_moment');
        $this->assertStringContainsString("child_id={$kid->id}", $moment['href']);
        $this->assertStringContainsString('target_lemo=20', $moment['href']);

        $this->postJson('/dashboard/product-moments/shown', [
            'type' => $moment['type'],
            'subject_key' => $moment['subject_key'],
        ])->assertNoContent();

        $this->assertDatabaseCount('product_moment_impressions', 1);
        $this->actingAs($parent)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('product_moment', null);

        $this->actingAs($kid)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('product_moment.type', 'near_reward')
            ->assertJsonPath('product_moment.award_id', $award->id);
    }

    public function test_comeback_is_shown_after_six_inactive_days_and_has_priority(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));
        [$family, $parent, $kid] = $this->familyUsers();

        Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Movie night',
            'price_lemo' => 10,
            'created_by' => $parent->id,
        ]);
        app(WalletService::class)->credit($kid->id, 8, 'Test balance', $parent->id);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Earlier goal',
            'target_lemo' => 2,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'completed_at' => now()->subDays(7),
        ]);
        $todayGoal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Back today',
            'target_lemo' => 2,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'completed_at' => now(),
        ]);

        $response = $this->actingAs($parent)->getJson('/dashboard/summary');
        $response->assertOk()
            ->assertJsonPath('product_moment.type', 'comeback')
            ->assertJsonPath('product_moment.goal_id', $todayGoal->id)
            ->assertJsonPath('product_moment.inactive_days', 6);

        $moment = $response->json('product_moment');
        $this->postJson('/dashboard/product-moments/shown', [
            'type' => $moment['type'],
            'subject_key' => $moment['subject_key'],
        ])->assertNoContent();

        $this->actingAs($parent)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('product_moment.type', 'near_reward');
    }

    public function test_comeback_respects_the_thirty_day_cooldown(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));
        [$family, $parent, $kid] = $this->familyUsers();

        ProductMomentImpression::query()->create([
            'family_id' => $family->id,
            'audience_key' => 'parents',
            'moment_type' => 'comeback',
            'subject_key' => 'kid:1:date:old',
            'fingerprint' => ProductMomentImpression::fingerprint($family->id, 'parents', 'comeback', 'kid:1:date:old'),
            'shown_at' => now()->subDays(10),
        ]);

        foreach ([7, 0] as $daysAgo) {
            Goal::query()->create([
                'family_id' => $family->id,
                'child_id' => $kid->id,
                'title' => "Goal {$daysAgo}",
                'target_lemo' => 2,
                'status' => Goal::STATUS_COMPLETED,
                'created_by' => $parent->id,
                'completed_at' => now()->subDays($daysAgo),
            ]);
        }

        $this->actingAs($parent)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('product_moment', null);
    }

    private function familyUsers(): array
    {
        $family = Family::query()->create(['name' => 'Product Moment Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
            'onboarding_completed_at' => now(),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
            'name' => 'Mila',
        ]);

        return [$family, $parent, $kid];
    }
}
