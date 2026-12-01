<?php

namespace Tests\Unit;

use App\Models\Family;
use App\Models\User;
use App\Services\WeeklyInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * College work scaffold.
 *
 * Planned tests:
 * - test_parent_gets_approval_bottleneck_insight_when_pending_work_exists
 * - test_parent_gets_reward_gap_insight_when_goals_outpace_rewards
 * - test_parent_gets_low_momentum_insight_when_week_has_no_progress
 * - test_kid_gets_reward_ready_insight_from_next_best_action
 */
class WeeklyInsightServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_gets_approval_bottleneck_insight_when_pending_work_exists(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);

        $insight = $this->service()->forUser($parent, $this->parentContext([
            'pending_redemptions' => 1,
            'next_best_action' => [
                'type' => 'review_pending_redemption',
                'href' => '/awards-manage?tab=pending&redemption=7',
            ],
        ]));

        $this->assertNotNull($insight);
        $this->assertSame('approval_bottleneck', $insight['type']);
        $this->assertSame('attention', $insight['status_key']);
        $this->assertSame('/awards-manage?tab=pending&redemption=7', $insight['href']);
        $this->assertSame('review_pending_redemption', $insight['cta_type']);
        $this->assertSame(1, $insight['pending_total']);
    }

    public function test_parent_gets_reward_gap_insight_when_goals_outpace_rewards(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);

        $insight = $this->service()->forUser($parent, $this->parentContext([
            'goals_completed' => 6,
            'rewards_redeemed' => 1,
            'next_best_action' => [
                'type' => 'create_small_reward',
                'href' => '/awards-manage?suggestion=create_lower_cost_reward&recommended_cost=10&source=dashboard_retention',
            ],
        ]));

        $this->assertNotNull($insight);
        $this->assertSame('reward_gap', $insight['type']);
        $this->assertSame('rewardGap', $insight['status_key']);
        $this->assertSame('create_small_reward', $insight['cta_type']);
        $this->assertSame(6, $insight['goals_completed']);
        $this->assertSame(1, $insight['rewards_redeemed']);
        $this->assertStringContainsString('/awards-manage?', $insight['href']);
    }

    public function test_parent_gets_low_momentum_insight_when_week_has_no_progress(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);

        $insight = $this->service()->forUser($parent, $this->parentContext());

        $this->assertNotNull($insight);
        $this->assertSame('low_momentum', $insight['type']);
        $this->assertSame('reset', $insight['status_key']);
        $this->assertSame('create_easy_goal', $insight['cta_type']);
        $this->assertStringContainsString('/family-goals?', $insight['href']);
        $this->assertStringContainsString('create=1', $insight['href']);
        $this->assertStringContainsString('source=weekly_insight', $insight['href']);
    }

    public function test_kid_gets_reward_ready_insight_from_next_best_action(): void
    {
        $family = $this->createFamily();
        $kid = $this->createKid($family);

        $insight = $this->service()->forUser($kid, $this->kidContext([
            'next_best_action' => [
                'type' => 'redeem_first_reward',
                'href' => '/awards?tab=shop&award=11',
                'reward_title' => 'Ice cream',
                'reward_price_lemo' => 10,
            ],
        ]));

        $this->assertNotNull($insight);
        $this->assertSame('reward_ready', $insight['type']);
        $this->assertSame('rewardReady', $insight['status_key']);
        $this->assertSame('redeem_first_reward', $insight['cta_type']);
        $this->assertSame('/awards?tab=shop&award=11', $insight['href']);
        $this->assertSame('Ice cream', $insight['reward_title']);
        $this->assertSame(10, $insight['reward_price_lemo']);
    }

    protected function service(): WeeklyInsightService
    {
        return app(WeeklyInsightService::class);
    }

    protected function createFamily(array $attributes = []): Family
    {
        return Family::query()->create(array_merge([
            'name' => 'Weekly Insight Family',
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

    protected function parentContext(array $overrides = []): array
    {
        return array_merge([
            'goals_completed' => 0,
            'goals_created' => 0,
            'rewards_redeemed' => 0,
            'pending_redemptions' => 0,
            'pending_suggestions' => 0,
            'pending_goals' => 0,
            'next_best_action' => null,
        ], $overrides);
    }

    protected function kidContext(array $overrides = []): array
    {
        return array_merge([
            'next_best_action' => null,
        ], $overrides);
    }
}
