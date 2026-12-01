<?php

namespace Tests\Feature\Onboarding;

use App\Models\Award;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleRoutineOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_create_article_routine_goals_and_finish_onboarding_with_reward(): void
    {
        $family = Family::query()->create(['name' => 'Routine Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => null,
            'onboarding_step' => 2,
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $this->actingAs($parent)
            ->from('/onboarding')
            ->post('/onboarding/goal', [
                'child_id' => $kid->id,
                'goals' => [
                    ['title' => 'Make the bed', 'target_lemo' => 5],
                    ['title' => 'Brush teeth', 'target_lemo' => 5],
                    ['title' => 'Pack the school bag', 'target_lemo' => 5],
                ],
            ])
            ->assertRedirect('/onboarding');

        $this->assertSame(3, Goal::query()
            ->where('family_id', $family->id)
            ->where('child_id', $kid->id)
            ->where('status', Goal::STATUS_ACTIVE)
            ->count());

        $this->actingAs($parent)
            ->post('/onboarding/award', [
                'title' => 'Choose dessert',
                'price_lemo' => 10,
            ])
            ->assertRedirect(route('onboarding'));

        $this->assertDatabaseHas('awards', [
            'family_id' => $family->id,
            'title' => 'Choose dessert',
            'price_lemo' => 10,
        ]);
        $this->assertSame(1, Award::query()->where('family_id', $family->id)->count());
        // The reward leaves one step: the first win. Finishing it ends onboarding.
        $this->assertNull($parent->fresh()->onboarding_completed_at);
        $this->assertSame(4, $parent->fresh()->onboarding_step);

        $this->actingAs($parent->fresh())
            ->post('/onboarding/complete')
            ->assertRedirect(route('dashboard'));
        $this->assertNotNull($parent->fresh()->onboarding_completed_at);
    }

    public function test_routine_goals_must_belong_to_the_parents_family(): void
    {
        $family = Family::query()->create(['name' => 'Main Family']);
        $otherFamily = Family::query()->create(['name' => 'Other Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => null,
        ]);
        $otherKid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $otherFamily->id,
        ]);

        $this->actingAs($parent)
            ->from('/onboarding')
            ->post('/onboarding/goal', [
                'child_id' => $otherKid->id,
                'goals' => [
                    ['title' => 'Foreign goal', 'target_lemo' => 5],
                ],
            ])
            ->assertRedirect('/onboarding')
            ->assertSessionHasErrors('child_id');

        $this->assertDatabaseMissing('goals', ['title' => 'Foreign goal']);
    }
}
