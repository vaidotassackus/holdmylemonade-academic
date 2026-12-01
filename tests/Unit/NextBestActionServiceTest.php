<?php

namespace Tests\Unit;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\AwardSuggestion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Services\NextBestActionService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * College work scaffold.
 *
 * Planned tests:
 * - test_parent_prioritizes_pending_redemption_over_growth_actions
 * - test_parent_prioritizes_pending_suggestion_over_pending_goal
 * - test_parent_suggests_easy_goal_after_first_success_when_active_goals_are_low
 * - test_kid_gets_redeem_first_reward_when_balance_is_enough
 */
class NextBestActionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_prioritizes_pending_redemption_over_growth_actions(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);
        $kid = $this->createKid($family);
        $award = $this->createAward($family, $parent, [
            'title' => 'Movie night',
            'price_lemo' => 15,
        ]);

        $this->createPendingRedemption($family, $kid, $award);
        $this->createActiveGoal($family, $kid);

        $action = $this->service()->forUser($parent);

        $this->assertNotNull($action);
        $this->assertSame('review_pending_redemption', $action['type']);
        $this->assertSame('pending_redemption_needs_approval', $action['reason']);
        $this->assertStringContainsString('/awards-manage?', $action['href']);
        $this->assertStringContainsString('tab=pending', $action['href']);
        $this->assertSame('Movie night', $action['award_title']);
    }

    public function test_parent_prioritizes_pending_suggestion_over_pending_goal(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);
        $kid = $this->createKid($family);

        $suggestion = $this->createPendingSuggestion($family, $kid, [
            'title' => 'Trip to the cinema',
        ]);
        $this->createPendingGoal($family, $kid, [
            'title' => 'Tidy the desk',
        ]);

        $action = $this->service()->forUser($parent);

        $this->assertNotNull($action);
        $this->assertSame('review_pending_suggestion', $action['type']);
        $this->assertSame('pending_suggestion_needs_review', $action['reason']);
        $this->assertStringContainsString('/awards-manage?', $action['href']);
        $this->assertStringContainsString('tab=suggestions', $action['href']);
        $this->assertStringContainsString('suggestion='.$suggestion->id, $action['href']);
        $this->assertSame('Trip to the cinema', $action['award_title']);
    }

    public function test_parent_suggests_easy_goal_after_first_success_when_active_goals_are_low(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);
        $kid = $this->createKid($family);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Completed goal',
            'target_lemo' => 5,
            'progress_lemo' => 5,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'approved_by' => $parent->id,
            'approved_at' => now(),
            'completed_at' => now(),
        ]);

        $action = $this->service()->forUser($parent);

        $this->assertNotNull($action);
        $this->assertSame('create_easy_goal', $action['type']);
        $this->assertSame('low_active_goals_after_first_win', $action['reason']);
        $this->assertStringContainsString('/family-goals?', $action['href']);
        $this->assertStringContainsString('create=1', $action['href']);
        $this->assertStringContainsString('target_lemo=5', $action['href']);
    }

    public function test_kid_gets_redeem_first_reward_when_balance_is_enough(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);
        $kid = $this->createKid($family);
        $award = $this->createAward($family, $parent, [
            'title' => 'Ice cream',
            'price_lemo' => 10,
        ]);

        $this->wallet()->credit($kid->id, 10, 'seed_balance');

        $action = $this->service()->forUser($kid);

        $this->assertNotNull($action);
        $this->assertSame('redeem_first_reward', $action['type']);
        $this->assertSame('affordable_reward_ready', $action['reason']);
        $this->assertSame('Ice cream', $action['reward_title']);
        $this->assertSame(10, $action['reward_price_lemo']);
        $this->assertStringContainsString('/awards?', $action['href']);
        $this->assertStringContainsString('tab=shop', $action['href']);
        $this->assertStringContainsString('award='.$award->id, $action['href']);
    }

    protected function service(): NextBestActionService
    {
        return app(NextBestActionService::class);
    }

    protected function wallet(): WalletService
    {
        return app(WalletService::class);
    }

    protected function createFamily(array $attributes = []): Family
    {
        return Family::query()->create(array_merge([
            'name' => 'Next Action Family',
            'default_locale' => 'lt',
            'is_premium' => false,
        ], $attributes));
    }

    protected function createParent(Family $family, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Parent User',
            'role' => 'parent',
            'family_id' => $family->id,
        ], $attributes));
    }

    protected function createKid(Family $family, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Kid User',
            'role' => 'kid',
            'family_id' => $family->id,
            'timezone' => 'UTC',
        ], $attributes));
    }

    protected function createPendingGoal(Family $family, User $kid, array $attributes = []): Goal
    {
        return Goal::query()->create(array_merge([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Pending goal',
            'target_lemo' => 5,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_PENDING,
            'created_by' => $kid->id,
        ], $attributes));
    }

    protected function createActiveGoal(Family $family, User $kid, array $attributes = []): Goal
    {
        return Goal::query()->create(array_merge([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Active goal',
            'target_lemo' => 5,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $kid->id,
        ], $attributes));
    }

    protected function createAward(Family $family, User $parent, array $attributes = []): Award
    {
        return Award::query()->create(array_merge([
            'family_id' => $family->id,
            'title' => 'Reward',
            'description' => 'Reward description',
            'price_lemo' => 10,
            'created_by' => $parent->id,
        ], $attributes));
    }

    protected function createPendingRedemption(Family $family, User $kid, Award $award): AwardRedemption
    {
        return AwardRedemption::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'award_id' => $award->id,
            'status' => 'pending',
            'award_title' => $award->title,
            'award_description' => $award->description,
            'award_price_lemo' => $award->price_lemo,
            'award_created_by' => $award->created_by,
        ]);
    }

    protected function createPendingSuggestion(Family $family, User $kid, array $attributes = []): AwardSuggestion
    {
        return AwardSuggestion::query()->create(array_merge([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Suggested reward',
            'description' => 'Suggested reward description',
            'price_lemo' => 12,
            'status' => 'pending',
        ], $attributes));
    }
}
