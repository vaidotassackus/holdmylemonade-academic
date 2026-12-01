<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardSavingGoal;
use App\Models\Family;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The goals screen is where a kid lands, so the reward they are working towards
 * has to be visible there, not only behind a tap on /awards.
 */
class KidGoalsSavingGoalHeaderTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::query()->create(['name' => 'Saving Family']);
        $this->parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
            'onboarding_completed_at' => now(),
        ]);
        $this->kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $this->family->id,
            'name' => 'Rugile',
        ]);
    }

    private function award(string $title, int $price): Award
    {
        return Award::query()->create([
            'family_id' => $this->family->id,
            'title' => $title,
            'price_lemo' => $price,
            'created_by' => $this->parent->id,
        ]);
    }

    private function credit(int $amount): void
    {
        WalletTransaction::query()->create([
            'user_id' => $this->kid->id,
            'amount' => $amount,
            'reason' => 'Goal completion',
            'created_by' => $this->parent->id,
        ]);
    }

    public function test_the_goals_screen_carries_the_award_the_kid_is_saving_for(): void
    {
        $chosen = $this->award('Lego traukinys', 10);
        $this->award('Kino vakaras', 4);

        AwardSavingGoal::query()->create([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'award_id' => $chosen->id,
        ]);
        $this->credit(7);

        $this->actingAs($this->kid->fresh())
            ->get('/goals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Goals/KidIndex')
                // The chosen award wins over the cheaper one.
                ->where('savingGoal.award_title', 'Lego traukinys')
                ->where('savingGoal.balance', 7)
                ->where('savingGoal.price_lemo', 10)
                ->where('savingGoal.remaining_lemo', 3)
                ->where('savingGoal.progress', 70)
                ->where('savingGoal.can_redeem', false)
            );
    }

    public function test_a_kid_without_a_chosen_award_still_sees_the_nearest_one(): void
    {
        $this->award('Kino vakaras', 4);
        $this->award('Lego traukinys', 10);
        $this->credit(2);

        $this->actingAs($this->kid->fresh())
            ->get('/goals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('savingGoal.award_title', 'Kino vakaras')
                ->where('savingGoal.remaining_lemo', 2)
                ->where('savingGoal.progress', 50)
            );
    }

    public function test_an_affordable_award_is_marked_ready(): void
    {
        $this->award('Kino vakaras', 4);
        $this->credit(9);

        $this->actingAs($this->kid->fresh())
            ->get('/goals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('savingGoal.can_redeem', true)
                ->where('savingGoal.remaining_lemo', 0)
                ->where('savingGoal.progress', 100)
            );
    }

    public function test_a_family_with_no_awards_gets_no_header_instead_of_an_error(): void
    {
        $this->credit(5);

        $this->actingAs($this->kid->fresh())
            ->get('/goals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Goals/KidIndex')
                ->where('savingGoal', null)
            );
    }
}
