<?php

namespace Tests\Feature\Api;

use App\Models\Award;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserInsightState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Insight nudges with their one-tap actions, the first steps of a new
 * parent and the once-per-family Premium offer, as the native app uses them.
 */
class NativeInsightActionsAndFirstStepsTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);

        $this->family = Family::query()->create(['name' => 'Nudge Family']);
        $this->parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
            'onboarding_completed_at' => now(),
        ]);
        FamilyMember::query()->create([
            'user_id' => $this->parent->id,
            'family_id' => $this->family->id,
            'role_in_family' => 'mother',
            'is_primary' => true,
        ]);
        $this->kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $this->family->id,
            'username' => 'nudge-kid',
        ]);
    }

    private function makePremium(): void
    {
        $this->family->premiumSubscriptions()->create([
            'provider' => 'demo',
            'status' => 'active',
        ]);
    }

    private function stalledGoal(): Goal
    {
        $goal = Goal::query()->create([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'created_by' => $this->parent->id,
            'title' => 'Read 20 pages',
            'description' => 'Any book you like',
            'target_lemo' => 10,
            'status' => Goal::STATUS_ACTIVE,
        ]);
        $goal->forceFill(['created_at' => now()->subDays(12)])->save();

        return $goal;
    }

    private function newParent(): User
    {
        $family = Family::query()->create(['name' => 'Fresh Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => null,
            'onboarding_skipped_at' => null,
        ]);
        FamilyMember::query()->create([
            'user_id' => $parent->id,
            'family_id' => $family->id,
            'role_in_family' => 'father',
            'is_primary' => true,
        ]);

        return $parent;
    }

    public function test_a_stalled_goal_nudge_carries_an_easier_goal_draft(): void
    {
        $this->makePremium();
        $this->stalledGoal();
        Sanctum::actingAs($this->parent);

        $nudges = collect($this->getJson('/api/v1/insights', ['Accept-Language' => 'en'])
            ->assertOk()
            ->json('nudges'));

        $nudge = $nudges->firstWhere('id', 'stagnant_goals');
        $this->assertNotNull($nudge);
        $this->assertSame('create_easier_goal', $nudge['action']['type']);
        $this->assertSame($this->kid->id, $nudge['action']['child_id']);
        $this->assertSame('Read 10 pages', $nudge['action']['title']);
        $this->assertSame('Any book you like', $nudge['action']['description']);
        $this->assertSame(5, $nudge['action']['target_lemo']);
        $this->assertNull($nudge['action']['recommended_cost']);
    }

    public function test_a_dismissed_or_acted_on_nudge_stays_away(): void
    {
        $this->makePremium();
        $this->stalledGoal();
        Sanctum::actingAs($this->parent);

        $this->postJson('/api/v1/insights/state', ['insight_id' => 'stagnant_goals', 'status' => 'dismissed'])
            ->assertOk()
            ->assertJsonPath('state.status', 'dismissed');

        $ids = collect($this->getJson('/api/v1/insights')->assertOk()->json('nudges'))->pluck('id');
        $this->assertNotContains('stagnant_goals', $ids);

        // A day later it is back; acting on it hides it for two weeks.
        $this->travel(2)->days();
        $ids = collect($this->getJson('/api/v1/insights')->assertOk()->json('nudges'))->pluck('id');
        $this->assertContains('stagnant_goals', $ids);

        $this->postJson('/api/v1/insights/state', ['insight_id' => 'stagnant_goals', 'status' => 'acted_on'])
            ->assertOk()
            ->assertJsonPath('state.status', 'acted_on');

        $this->travel(10)->days();
        $ids = collect($this->getJson('/api/v1/insights')->assertOk()->json('nudges'))->pluck('id');
        $this->assertNotContains('stagnant_goals', $ids);

        $this->assertSame(1, UserInsightState::query()->where('user_id', $this->parent->id)->count());
    }

    public function test_insight_state_is_for_parents_and_needs_both_fields(): void
    {
        Sanctum::actingAs($this->parent);
        $this->postJson('/api/v1/insights/state', ['insight_id' => 'stagnant_goals'])->assertStatus(422);
        $this->postJson('/api/v1/insights/state', ['insight_id' => 'x', 'status' => 'gone'])->assertStatus(422);

        Sanctum::actingAs($this->kid);
        $this->postJson('/api/v1/insights/state', ['insight_id' => 'stagnant_goals', 'status' => 'dismissed'])
            ->assertForbidden();
    }

    public function test_dashboard_walks_a_new_parent_through_the_first_steps(): void
    {
        $parent = $this->newParent();
        Sanctum::actingAs($parent);

        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('family_start.step', 'child')
            ->assertJsonPath('family_start.completed', 0)
            ->assertJsonPath('family_start.total', 3)
            ->assertJsonMissingPath('family_start.href');

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $parent->family_id,
            'name' => 'Mila',
            'username' => 'fresh-kid',
        ]);

        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('family_start.step', 'goal')
            ->assertJsonPath('family_start.completed', 1)
            ->assertJsonPath('family_start.child_name', 'Mila');

        Goal::query()->create([
            'family_id' => $parent->family_id,
            'child_id' => $kid->id,
            'created_by' => $parent->id,
            'title' => 'Make the bed',
            'target_lemo' => 3,
            'status' => Goal::STATUS_ACTIVE,
        ]);

        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('family_start.step', 'award')
            ->assertJsonPath('family_start.completed', 2);

        // Nothing to finish before the reward exists.
        $this->postJson('/api/v1/onboarding/complete')->assertStatus(422);
        $this->assertNull($parent->fresh()->onboarding_completed_at);

        Award::query()->create([
            'family_id' => $parent->family_id,
            'created_by' => $parent->id,
            'title' => 'Movie night',
            'price_lemo' => 20,
        ]);

        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('family_start', null);

        $this->postJson('/api/v1/onboarding/complete')
            ->assertOk()
            ->assertJsonPath('completed', true);
        $this->assertNotNull($parent->fresh()->onboarding_completed_at);
    }

    public function test_skipping_the_first_steps_ends_them_and_leaves_rewards(): void
    {
        $parent = $this->newParent();
        Sanctum::actingAs($parent);

        $this->postJson('/api/v1/onboarding/skip')
            ->assertOk()
            ->assertJsonPath('skipped', true);

        $this->assertNotNull($parent->fresh()->onboarding_skipped_at);
        $this->assertTrue(Award::query()->where('family_id', $parent->family_id)->exists());

        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('family_start', null);
    }

    public function test_an_adult_invited_into_a_running_family_has_no_first_steps(): void
    {
        Goal::query()->create([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'created_by' => $this->kid->id,
            'title' => 'Feed the fish',
            'target_lemo' => 2,
            'status' => Goal::STATUS_ACTIVE,
        ]);
        Award::query()->create([
            'family_id' => $this->family->id,
            'created_by' => $this->parent->id,
            'title' => 'Ice cream',
            'price_lemo' => 10,
        ]);
        $invited = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
            'onboarding_completed_at' => null,
            'onboarding_skipped_at' => null,
        ]);

        Sanctum::actingAs($invited);
        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('family_start', null);
    }

    public function test_first_steps_are_not_for_kids_or_settled_parents(): void
    {
        Sanctum::actingAs($this->parent);
        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('family_start', null);

        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('family_start', null);
        $this->postJson('/api/v1/onboarding/skip')->assertForbidden();
        $this->postJson('/api/v1/onboarding/complete')->assertForbidden();
    }

    public function test_the_premium_offer_is_marked_shown_once(): void
    {
        Sanctum::actingAs($this->parent);

        $this->postJson('/api/v1/dashboard/premium-offer/shown')->assertNoContent();
        $shownAt = $this->family->fresh()->dashboard_premium_offer_shown_at;
        $this->assertNotNull($shownAt);

        $this->travel(3)->days();
        $this->postJson('/api/v1/dashboard/premium-offer/shown')->assertNoContent();
        $this->assertEquals($shownAt, $this->family->fresh()->dashboard_premium_offer_shown_at);

        $this->getJson('/api/v1/dashboard?fresh=1')
            ->assertOk()
            ->assertJsonPath('premium_upsell.eligible', false);

        Sanctum::actingAs($this->kid);
        $this->postJson('/api/v1/dashboard/premium-offer/shown')->assertForbidden();
    }
}
