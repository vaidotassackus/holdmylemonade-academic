<?php

namespace Tests\Feature\Insights;

use App\Models\Family;
use App\Models\Goal;
use App\Models\PremiumSubscription;
use App\Models\User;
use App\Models\UserInsightState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InsightsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_premium_parent_receives_expected_nudges(): void
    {
        [$parent] = $this->makePremiumInsightFixture();

        $this->actingAs($parent)
            ->get('/insights')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Insights/Index')
                ->where('isPremium', true)
                ->has('insights.nudges', 2)
                ->where('insights.nudges.0.id', 'low_completion')
                ->where('insights.nudges.1.id', 'low_redemption')
                ->where('insightStateMap', [])
            );
    }

    public function test_insights_page_returns_hidden_nudges_with_state_for_client_filtering(): void
    {
        [$parent] = $this->makePremiumInsightFixture();

        UserInsightState::query()->create([
            'user_id' => $parent->id,
            'insight_id' => 'low_completion',
            'status' => 'dismissed',
            'dismissed_at' => now(),
            'hidden_until' => now()->addDays(7),
        ]);

        UserInsightState::query()->create([
            'user_id' => $parent->id,
            'insight_id' => 'low_redemption',
            'status' => 'acted_on',
            'acted_at' => now(),
            'hidden_until' => now()->addDays(14),
        ]);

        $this->actingAs($parent)
            ->get('/insights')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Insights/Index')
                ->where('isPremium', true)
                ->has('insights.nudges', 2)
                ->where('insights.nudges.0.id', 'low_completion')
                ->where('insights.nudges.1.id', 'low_redemption')
                ->where('insightStateMap.low_completion.status', 'dismissed')
                ->where('insightStateMap.low_redemption.status', 'acted_on')
            );
    }

    public function test_large_history_is_aggregated_without_hydrating_old_goals(): void
    {
        [$parent, $kid, $family] = $this->makePremiumInsightFixture();
        $rows = array_fill(0, 1000, [
            'family_id' => $family->id, 'child_id' => $kid->id, 'created_by' => $parent->id,
            'title' => 'Old completed goal', 'target_lemo' => 5, 'progress_lemo' => 5,
            'status' => 'completed', 'created_at' => now()->subDays(100), 'completed_at' => now()->subDays(99),
        ]);
        Goal::query()->insert($rows);
        $hydratedHistory = 0;
        Goal::retrieved(function (Goal $goal) use (&$hydratedHistory): void {
            if ($goal->title === 'Old completed goal') {
                $hydratedHistory++;
            }
        });

        $this->actingAs($parent)->get('/insights')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('insights.summary.goals_total', 1005)
            ->where('insights.summary.goals_completed', 1002)
            ->where('insights.summary.lemo_earned', 5025)
            ->where('insights.summary.completed_7d', 2)
            ->where('insights.summary.avg_completion_days', 1)
            ->where('insights.kids.0.active_goals', 3)
            ->where('insights.kids.0.completed_30d', 2)
        );
        $this->assertSame(0, $hydratedHistory);
    }

    public function test_stagnant_counts_are_not_limited_to_the_three_preview_goals(): void
    {
        [$parent, $kid, $family] = $this->makePremiumInsightFixture();
        Goal::query()->where('family_id', $family->id)->where('status', 'active')
            ->update(['created_at' => now()->subDays(9)]);
        Goal::query()->insert(array_fill(0, 10, [
            'family_id' => $family->id, 'child_id' => $kid->id, 'created_by' => $parent->id,
            'title' => 'Stagnant', 'target_lemo' => 5, 'status' => 'pending', 'created_at' => now()->subDays(6),
        ]));
        $this->actingAs($parent)->get('/insights')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('insights.summary.stagnant_goals_count', 12)
            ->where('insights.summary.oldest_stagnant_goal_days', 9)
            ->has('insights.stagnant_goals', 3)
            ->where('insights.kids.0.stagnant_goals', 12)
            ->where('insights.nudges.0.params.count', 12)
        );
    }

    private function makePremiumInsightFixture(): array
    {
        $family = Family::query()->create(['name' => 'Premium Insights Family']);

        PremiumSubscription::query()->create([
            'family_id' => $family->id,
            'provider' => 'manual',
            'plan_name' => 'pro',
            'status' => 'active',
            'started_at' => now()->subDay(),
        ]);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Completed one',
            'target_lemo' => 10,
            'progress_lemo' => 10,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'completed_at' => now()->subDays(3),
            'created_at' => now()->subDays(7),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Completed two',
            'target_lemo' => 15,
            'progress_lemo' => 15,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'completed_at' => now()->subDays(2),
            'created_at' => now()->subDays(6),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Active one',
            'target_lemo' => 10,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Active two',
            'target_lemo' => 10,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Pending',
            'target_lemo' => 10,
            'status' => Goal::STATUS_PENDING,
            'created_by' => $parent->id,
        ]);

        return [$parent, $kid, $family];
    }
}
