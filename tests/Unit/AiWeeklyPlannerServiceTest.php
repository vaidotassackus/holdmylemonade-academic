<?php

namespace Tests\Unit;

use App\Models\Family;
use App\Models\Goal;
use App\Models\Streak;
use App\Models\User;
use App\Services\AiWeeklyPlannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiWeeklyPlannerServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_builds_three_ranked_plans_with_use_links(): void
    {
        $family = Family::query()->create(['name' => 'Weekly Planner']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);

        $kid = User::factory()->create([
            'name' => 'Alex',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        Streak::query()->create([
            'user_id' => $kid->id,
            'current_streak' => 2,
            'longest_streak' => 5,
            'last_completion_date' => now()->subDays(2)->toDateString(),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Brush teeth morning and night',
            'description' => 'Complete dental hygiene routine.',
            'target_lemo' => 2,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'created_at' => now()->subDays(10),
            'completed_at' => now()->subDays(3),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Read before bed',
            'description' => 'Read for at least 10 minutes.',
            'target_lemo' => 2,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
        ]);

        $result = app(AiWeeklyPlannerService::class)->buildForParent($parent, [
            'focus' => 'streak',
            'week_intensity' => 'light',
            'goals_per_kid' => 2,
            'selected_kid_ids' => [$kid->id],
            'locale' => 'en',
            'seed' => 12345,
        ]);

        $this->assertTrue($result['has_kids']);
        $this->assertCount(3, $result['plans']);
        $this->assertSame('streak', $result['focus']);
        $this->assertSame('light', $result['week_intensity']);
        $this->assertSame(2, $result['goals_per_kid']);
        $this->assertArrayHasKey('fitness_model', $result);
        $this->assertArrayHasKey('baselines', $result);
        $this->assertArrayHasKey('weekly_session', $result);
        $this->assertNotEmpty($result['fitness_model']['formula']);
        $this->assertCount(3, $result['baselines']);
        $this->assertNotEmpty($result['weekly_session']['date_label']);

        $firstPlan = $result['plans'][0];
        $this->assertNotEmpty($firstPlan['summary']);
        $this->assertGreaterThan(0, $firstPlan['score']);
        $this->assertCount(1, $firstPlan['kids']);
        $this->assertCount(2, $firstPlan['kids'][0]['items']);

        foreach ($firstPlan['kids'][0]['items'] as $item) {
            $this->assertStringContainsString('/family-goals', $item['create_href']);
            $this->assertNotEmpty($item['reason']);
        }
    }

    public function test_service_keeps_locked_suggestions_in_generated_plans(): void
    {
        $family = Family::query()->create(['name' => 'Locked Planner']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);

        $kid = User::factory()->create([
            'name' => 'Mila',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Read before bed',
            'description' => 'Read for at least 10 minutes.',
            'target_lemo' => 2,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'created_at' => now()->subDays(8),
            'completed_at' => now()->subDays(2),
        ]);

        $initial = app(AiWeeklyPlannerService::class)->buildForParent($parent, [
            'focus' => 'balanced',
            'week_intensity' => 'normal',
            'goals_per_kid' => 2,
            'selected_kid_ids' => [$kid->id],
            'locale' => 'en',
            'seed' => 22222,
        ]);

        $lockedItemId = $initial['plans'][0]['kids'][0]['items'][0]['id'];

        $lockedResult = app(AiWeeklyPlannerService::class)->buildForParent($parent, [
            'focus' => 'balanced',
            'week_intensity' => 'normal',
            'goals_per_kid' => 2,
            'selected_kid_ids' => [$kid->id],
            'locked_candidate_ids' => [$lockedItemId],
            'locale' => 'en',
            'seed' => 22222,
        ]);

        $this->assertSame([$lockedItemId], $lockedResult['locked_candidate_ids']);
        $this->assertSame(1, $lockedResult['weekly_session']['locked_count']);
        $this->assertContains(
            $lockedItemId,
            collect($lockedResult['plans'][0]['kids'][0]['items'])->pluck('id')->all()
        );
    }
}
