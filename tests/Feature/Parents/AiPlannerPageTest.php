<?php

namespace Tests\Feature\Parents;

use App\Models\Family;
use App\Models\Goal;
use App\Models\Streak;
use App\Models\User;
use App\Services\AiWeeklyPlannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AiPlannerPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_open_hidden_ai_planner_page(): void
    {
        [$parent] = $this->makePlannerFixture();

        $this->actingAs($parent)
            ->get('/weekly-planner?focus=streak&week_intensity=push&goals_per_kid=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Parents/AiPlanner')
                ->where('planner.focus', 'streak')
                ->where('planner.week_intensity', 'push')
                ->where('planner.goals_per_kid', 2)
                ->where('planner.has_kids', true)
                ->has('planner.plans', 3)
                ->has('planner.kid_profiles', 2)
                ->where('planner.weekly_session.locked_count', 0)
                ->where('planner.available_kids.0.selected', true)
            );
    }

    public function test_kid_cannot_open_parent_ai_planner_page(): void
    {
        [, $kid] = $this->makePlannerFixture();

        $this->actingAs($kid)
            ->get('/weekly-planner')
            ->assertRedirect('/goals');
    }

    public function test_old_parent_weekly_planner_url_redirects_to_weekly_planner(): void
    {
        [$parent] = $this->makePlannerFixture();

        $this->actingAs($parent)
            ->get('/parents/weekly-planner')
            ->assertRedirect('/weekly-planner');
    }

    public function test_old_ai_planner_url_redirects_to_weekly_planner(): void
    {
        [$parent] = $this->makePlannerFixture();

        $this->actingAs($parent)
            ->get('/parents/ai-planner')
            ->assertRedirect('/weekly-planner');
    }

    public function test_parent_can_apply_full_ai_plan(): void
    {
        [$parent, $kidA, $kidB] = $this->makePlannerFixture();
        $initialCount = Goal::query()->count();

        $planner = app(AiWeeklyPlannerService::class)->buildForParent($parent, [
            'focus' => 'balanced',
            'goals_per_kid' => 2,
            'selected_kid_ids' => [$kidA->id, $kidB->id],
            'locale' => 'en',
            'seed' => 24680,
        ]);

        $this->actingAs($parent)
            ->post('/weekly-planner/apply', [
                'rank' => 1,
                'focus' => 'balanced',
                'week_intensity' => 'normal',
                'goals_per_kid' => 2,
                'kids' => [$kidA->id, $kidB->id],
                'seed' => $planner['algorithm']['seed'],
            ])
            ->assertRedirect('/family-goals?tab=active&source=ai_planner')
            ->assertSessionHas('success');

        $createdGoals = Goal::query()
            ->where('family_id', $parent->family_id)
            ->where('created_by', $parent->id)
            ->where('status', Goal::STATUS_ACTIVE)
            ->whereIn('child_id', [$kidA->id, $kidB->id])
            ->get();

        $this->assertSame($initialCount + 4, Goal::query()->count());
        $this->assertGreaterThanOrEqual(4, $createdGoals->count());
        $this->assertTrue($createdGoals->every(fn (Goal $goal) => ! empty($goal->title)));
    }

    private function makePlannerFixture(): array
    {
        $family = Family::query()->create(['name' => 'Planner Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kidA = User::factory()->create([
            'name' => 'Mike',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $kidB = User::factory()->create([
            'name' => 'Emma',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        Streak::query()->create([
            'user_id' => $kidA->id,
            'current_streak' => 4,
            'longest_streak' => 7,
            'last_completion_date' => now()->subDay()->toDateString(),
        ]);

        Streak::query()->create([
            'user_id' => $kidB->id,
            'current_streak' => 1,
            'longest_streak' => 3,
            'last_completion_date' => now()->subDays(3)->toDateString(),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kidA->id,
            'title' => 'Finish homework by 19:00',
            'description' => 'Do homework independently.',
            'target_lemo' => 4,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'created_at' => now()->subDays(6),
            'completed_at' => now()->subDays(2),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kidA->id,
            'title' => 'Read for 20 minutes',
            'description' => 'Read before bed.',
            'target_lemo' => 3,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kidB->id,
            'title' => 'Make your bed every morning',
            'description' => 'Do it for a week.',
            'target_lemo' => 5,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $parent->id,
            'created_at' => now()->subDays(8),
            'completed_at' => now()->subDays(1),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kidB->id,
            'title' => 'Tidy room and take out trash',
            'description' => 'Keep the room clean.',
            'target_lemo' => 3,
            'status' => Goal::STATUS_PENDING,
            'created_by' => $parent->id,
        ]);

        return [$parent, $kidA, $kidB, $family];
    }
}
