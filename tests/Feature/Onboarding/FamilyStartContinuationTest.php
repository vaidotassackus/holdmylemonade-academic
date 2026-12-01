<?php

namespace Tests\Feature\Onboarding;

use App\Models\Award;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FamilyStartContinuationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_continues_with_the_child_step_when_no_child_exists(): void
    {
        [$parent] = $this->createFamily();

        $this->actingAs($parent)
            ->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('familyStartContinuation.step', 'child')
                ->where('familyStartContinuation.completed', 0)
                ->where('familyStartContinuation.total', 3)
                ->where('familyStartContinuation.child_name', null)
                ->where('familyStartContinuation.href', '/onboarding?resume=1&from=dashboard')
            );
    }

    public function test_dashboard_continues_with_the_goal_step_after_a_child_is_added(): void
    {
        [$parent, $family] = $this->createFamily();
        User::factory()->create([
            'name' => 'Mila',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $this->actingAs($parent)
            ->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('familyStartContinuation.step', 'goal')
                ->where('familyStartContinuation.completed', 1)
                ->where('familyStartContinuation.child_name', 'Mila')
            );
    }

    public function test_dashboard_continues_with_the_award_step_after_a_goal_is_created(): void
    {
        [$parent, $family] = $this->createFamily();
        $kid = User::factory()->create([
            'name' => 'Mila',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $this->createGoal($parent, $kid);

        $this->actingAs($parent)
            ->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('familyStartContinuation.step', 'award')
                ->where('familyStartContinuation.completed', 2)
                ->where('familyStartContinuation.child_name', 'Mila')
            );
    }

    public function test_resume_opens_the_latest_reachable_onboarding_step(): void
    {
        [$parent, $family] = $this->createFamily();
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $this->createGoal($parent, $kid);

        $this->actingAs($parent)
            ->get('/onboarding?resume=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Index')
                ->where('currentStep', 3)
            );
    }

    public function test_existing_onboarding_award_leaves_only_the_first_win_step(): void
    {
        [$parent, $family] = $this->createFamily();
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $this->createGoal($parent, $kid);
        Award::query()->create([
            'family_id' => $family->id,
            'created_by' => $parent->id,
            'title' => 'Movie night',
            'price_lemo' => 10,
        ]);

        $this->actingAs($parent)
            ->get('/app')
            ->assertRedirect('/onboarding');

        // The parent's saved step is still 0, but nothing before the first win is left to do.
        $this->actingAs($parent)
            ->get('/onboarding')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Index')
                ->where('currentStep', 4)
                ->where('completionSummary.goal_status', 'active')
            );
        $this->assertNull($parent->fresh()->onboarding_completed_at);

        $this->actingAs($parent)
            ->post('/onboarding/complete')
            ->assertRedirect(route('dashboard'));
        $this->assertNotNull($parent->fresh()->onboarding_completed_at);
    }

    private function createFamily(): array
    {
        $family = Family::query()->create(['name' => 'Continuation Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => null,
            'onboarding_skipped_at' => null,
            'onboarding_step' => 0,
        ]);

        return [$parent, $family];
    }

    private function createGoal(User $parent, User $kid): Goal
    {
        return Goal::query()->create([
            'family_id' => $parent->family_id,
            'child_id' => $kid->id,
            'created_by' => $parent->id,
            'approved_by' => $parent->id,
            'title' => 'Read for 10 minutes',
            'target_lemo' => 5,
            'status' => Goal::STATUS_ACTIVE,
            'approved_at' => now(),
        ]);
    }
}
