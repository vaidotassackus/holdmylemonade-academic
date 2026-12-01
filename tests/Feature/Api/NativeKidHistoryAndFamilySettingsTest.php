<?php

namespace Tests\Feature\Api;

use App\Models\Award;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\Goal;
use App\Models\GoalReflection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * What the native app took over from the web after the first parity pass:
 * a kid's saving goal, goal history with reflections, and the family's
 * streak bonus rule.
 */
class NativeKidHistoryAndFamilySettingsTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::query()->create(['name' => 'History Family']);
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
            'username' => 'history-kid',
        ]);
    }

    private function makePremium(): void
    {
        $this->family->premiumSubscriptions()->create([
            'provider' => 'demo',
            'status' => 'active',
        ]);
    }

    private function award(array $overrides = []): Award
    {
        return Award::query()->create(array_merge([
            'family_id' => $this->family->id,
            'created_by' => $this->parent->id,
            'title' => 'Zoo trip',
            'price_lemo' => 40,
        ], $overrides));
    }

    private function finishedGoal(array $overrides = []): Goal
    {
        return Goal::query()->create(array_merge([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'created_by' => $this->parent->id,
            'title' => 'Feed the cat',
            'target_lemo' => 4,
            'progress_lemo' => 4,
            'status' => Goal::STATUS_COMPLETED,
            'completed_at' => now(),
        ], $overrides));
    }

    public function test_kid_sets_and_clears_the_saving_goal(): void
    {
        $award = $this->award();
        Sanctum::actingAs($this->kid);

        $this->postJson("/api/v1/awards/{$award->id}/saving-goal")
            ->assertOk()
            ->assertJsonPath('saving_goal.award_id', $award->id);

        $this->getJson('/api/v1/awards/shop')
            ->assertOk()
            ->assertJsonPath('saving_goal.award_id', $award->id);

        $this->deleteJson('/api/v1/awards/saving-goal')
            ->assertOk()
            ->assertJsonPath('saving_goal', null);

        // Clearing must not have been read as "delete award saving-goal".
        $this->assertDatabaseHas('awards', ['id' => $award->id]);
    }

    public function test_saving_goal_is_for_kids_and_their_own_family_only(): void
    {
        $award = $this->award();

        Sanctum::actingAs($this->parent);
        $this->postJson("/api/v1/awards/{$award->id}/saving-goal")->assertForbidden();

        $otherFamily = Family::query()->create(['name' => 'Other Family']);
        $stranger = User::factory()->create(['role' => 'kid', 'family_id' => $otherFamily->id]);
        Sanctum::actingAs($stranger);
        $this->postJson("/api/v1/awards/{$award->id}/saving-goal")->assertNotFound();
    }

    public function test_kid_history_lists_finished_goals_with_reflections(): void
    {
        $withWords = $this->finishedGoal(['title' => 'Read 20 pages']);
        $this->finishedGoal(['title' => 'Make the bed', 'completed_at' => now()->subDay()]);
        GoalReflection::query()->create([
            'goal_id' => $withWords->id,
            'user_id' => $this->kid->id,
            'content' => 'The ending surprised me.',
            'feeling' => GoalReflection::FEELING_PROUD,
        ]);
        // Somebody else's and unfinished goals stay out.
        $this->finishedGoal(['title' => 'Still open', 'status' => 'active', 'completed_at' => null]);

        Sanctum::actingAs($this->kid);

        $response = $this->getJson('/api/v1/goals/history')->assertOk();

        $response
            ->assertJsonCount(2, 'goals')
            ->assertJsonPath('goals.0.title', 'Read 20 pages')
            ->assertJsonPath('goals.0.reflection.content', 'The ending surprised me.')
            ->assertJsonPath('goals.0.reflection.feeling', GoalReflection::FEELING_PROUD)
            ->assertJsonPath('goals.1.reflection', null)
            ->assertJsonPath('stats.total_completed', 2)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonCount(6, 'monthly_trend')
            ->assertJsonStructure(['calendar' => [['date', 'count']], 'freeze_dates', 'feelings']);

        $this->assertSame(2, collect($response->json('calendar'))->sum('count'));
    }

    public function test_history_is_for_kids(): void
    {
        Sanctum::actingAs($this->parent);

        $this->getJson('/api/v1/goals/history')->assertForbidden();
    }

    public function test_kid_writes_changes_and_deletes_a_reflection(): void
    {
        $goal = $this->finishedGoal();
        Sanctum::actingAs($this->kid);

        $this->postJson("/api/v1/goals/{$goal->id}/reflection", [
            'content' => 'I did it without a reminder.',
            'feeling' => GoalReflection::FEELING_HAPPY,
        ])->assertOk()->assertJsonPath('reflection.feeling', GoalReflection::FEELING_HAPPY);

        $this->putJson("/api/v1/goals/{$goal->id}/reflection", [
            'content' => 'Next time I start earlier.',
        ])->assertOk()->assertJsonPath('reflection.content', 'Next time I start earlier.');

        $this->deleteJson("/api/v1/goals/{$goal->id}/reflection")->assertOk();
        $this->assertDatabaseMissing('goal_reflections', ['goal_id' => $goal->id]);
    }

    public function test_reflection_needs_a_finished_goal_of_the_kid(): void
    {
        $open = $this->finishedGoal(['status' => 'active', 'completed_at' => null]);
        Sanctum::actingAs($this->kid);
        $this->postJson("/api/v1/goals/{$open->id}/reflection", ['content' => 'Too early'])
            ->assertStatus(422);

        $sibling = User::factory()->create(['role' => 'kid', 'family_id' => $this->family->id]);
        $theirs = $this->finishedGoal(['child_id' => $sibling->id]);
        $this->postJson("/api/v1/goals/{$theirs->id}/reflection", ['content' => 'Not mine'])
            ->assertForbidden();

        Sanctum::actingAs($this->parent);
        $this->postJson("/api/v1/goals/{$theirs->id}/reflection", ['content' => 'A parent'])
            ->assertForbidden();
    }

    public function test_primary_parent_of_a_premium_family_changes_the_streak_bonus(): void
    {
        $this->makePremium();
        Sanctum::actingAs($this->parent);

        $this->putJson('/api/v1/family/streak-bonus', ['enabled' => true, 'type' => 'fixed', 'value' => 3])
            ->assertOk()
            ->assertJsonPath('streak_bonus.enabled', true)
            ->assertJsonPath('streak_bonus.type', 'fixed')
            ->assertJsonPath('streak_bonus.value', 3)
            ->assertJsonPath('streak_bonus.milestone', 7);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('family.streak_bonus.type', 'fixed')
            ->assertJsonPath('family.streak_bonus.value', 3);
    }

    public function test_streak_bonus_rejects_more_than_a_hundred_percent(): void
    {
        $this->makePremium();
        Sanctum::actingAs($this->parent);

        $this->putJson('/api/v1/family/streak-bonus', ['enabled' => true, 'type' => 'percent', 'value' => 150])
            ->assertStatus(422)
            ->assertJsonValidationErrors('value');
    }

    public function test_streak_bonus_needs_premium_and_the_primary_parent(): void
    {
        $rule = ['enabled' => true, 'type' => 'percent', 'value' => 10];

        Sanctum::actingAs($this->parent);
        $this->putJson('/api/v1/family/streak-bonus', $rule)->assertForbidden();

        $this->makePremium();
        $second = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
            'onboarding_completed_at' => now(),
        ]);
        FamilyMember::query()->create([
            'user_id' => $second->id,
            'family_id' => $this->family->id,
            'role_in_family' => 'father',
            'is_primary' => false,
        ]);
        Sanctum::actingAs($second);
        $this->putJson('/api/v1/family/streak-bonus', $rule)->assertForbidden();

        Sanctum::actingAs($this->kid);
        $this->putJson('/api/v1/family/streak-bonus', $rule)->assertForbidden();

        $this->assertFalse((bool) $this->family->fresh()->streak_bonus_enabled);
    }
}
