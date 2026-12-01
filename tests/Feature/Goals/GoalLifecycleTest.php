<?php

namespace Tests\Feature\Goals;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GoalLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_kid_goal_moves_pending_to_active_to_completed_and_credits_wallet_once(): void
    {
        Notification::fake();

        $family = Family::query()->create(['name' => 'Goal Lifecycle Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $createResponse = $this->actingAs($kid)->postJson('/goals/create-web', [
            'title' => 'Clean room',
            'target_lemo' => 5,
            'description' => 'Quick cleanup',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('goal.status', Goal::STATUS_PENDING)
            ->assertJsonPath('goal.child_id', $kid->id);

        $goalId = (int) $createResponse->json('goal.id');
        $goal = Goal::query()->findOrFail($goalId);

        $this->assertSame(Goal::STATUS_PENDING, $goal->status);
        $this->assertNull($goal->approved_by);
        $this->assertNull($goal->approved_at);

        $this->actingAs($parent)
            ->postJson("/goals/{$goal->id}/approve-web")
            ->assertOk()
            ->assertJsonPath('goal.status', Goal::STATUS_ACTIVE)
            ->assertJsonPath('goal.approved_by', $parent->id);

        $goal->refresh();
        $this->assertSame(Goal::STATUS_ACTIVE, $goal->status);
        $this->assertSame($parent->id, $goal->approved_by);
        $this->assertNotNull($goal->approved_at);

        $this->actingAs($kid)
            ->postJson("/goals/{$goal->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('goal.status', Goal::STATUS_COMPLETED)
            ->assertJsonPath('goal.progress_lemo', 5)
            ->assertJsonPath('balance', 5)
            ->assertJsonPath('is_first_family_completion', true);

        $goal->refresh();
        $this->assertSame(Goal::STATUS_COMPLETED, $goal->status);
        $this->assertNotNull($goal->completed_at);
        $this->assertSame(5, $goal->progress_lemo);

        $this->assertSame(1, WalletTransaction::query()->where('user_id', $kid->id)->count());
        $this->assertSame(5, (int) WalletTransaction::query()->where('user_id', $kid->id)->sum('amount'));

        $this->actingAs($kid)
            ->postJson("/goals/{$goal->id}/complete-web")
            ->assertStatus(409)
            ->assertJsonPath('code', 'already_completed');

        $this->assertSame(1, WalletTransaction::query()->where('user_id', $kid->id)->count());
        $this->assertSame(5, (int) WalletTransaction::query()->where('user_id', $kid->id)->sum('amount'));
    }

    public function test_parent_can_reopen_completed_goal_and_reverse_awarded_lemo(): void
    {
        $family = Family::query()->create(['name' => 'Goal Reopen Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'created_by' => $kid->id,
            'approved_by' => $parent->id,
            'approved_at' => now(),
            'completed_at' => now(),
            'title' => 'Read 20 pages',
            'target_lemo' => 5,
            'progress_lemo' => 5,
            'status' => Goal::STATUS_COMPLETED,
        ]);

        $completionCredit = WalletTransaction::query()->create([
            'user_id' => $kid->id,
            'amount' => 5,
            'reason' => 'Goal completion: Read 20 pages',
            'created_by' => $kid->id,
            'meta' => [
                'goal_id' => $goal->id,
                'type' => 'goal_completion',
            ],
        ]);

        $streakBonusCredit = WalletTransaction::query()->create([
            'user_id' => $kid->id,
            'amount' => 2,
            'reason' => 'Streak bonus: Read 20 pages',
            'created_by' => $kid->id,
            'meta' => [
                'goal_id' => $goal->id,
                'type' => 'streak_bonus',
            ],
        ]);

        DailyCompletion::query()->create([
            'user_id' => $kid->id,
            'completion_date' => now()->toDateString(),
            'goals_completed' => 1,
        ]);

        $this->actingAs($parent)
            ->postJson("/goals/{$goal->id}/reopen-web")
            ->assertOk()
            ->assertJsonPath('goal.status', Goal::STATUS_ACTIVE)
            ->assertJsonPath('goal.completed_at', null)
            ->assertJsonPath('goal.progress_lemo', 0)
            ->assertJsonPath('balance', 0)
            ->assertJsonPath('reversed_lemo', 7);

        $goal->refresh();
        $this->assertSame(Goal::STATUS_ACTIVE, $goal->status);
        $this->assertNull($goal->completed_at);
        $this->assertSame(0, $goal->progress_lemo);
        $this->assertSame(0, (int) WalletTransaction::query()->where('user_id', $kid->id)->sum('amount'));
        $this->assertDatabaseHas('daily_completions', [
            'user_id' => $kid->id,
            'completion_date' => today()->toDateTimeString(),
            'goals_completed' => 1,
        ]);

        $goalCompletionReversal = WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->where('amount', -5)
            ->firstOrFail();
        $this->assertSame('goal_completion_reversal', $goalCompletionReversal->meta['type']);
        $this->assertSame([$completionCredit->id], $goalCompletionReversal->meta['reversed_transaction_ids']);

        $streakBonusReversal = WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->where('amount', -2)
            ->firstOrFail();
        $this->assertSame('streak_bonus_reversal', $streakBonusReversal->meta['type']);
        $this->assertSame([$streakBonusCredit->id], $streakBonusReversal->meta['reversed_transaction_ids']);

        $this->actingAs($parent)
            ->postJson("/goals/{$goal->id}/reopen-web")
            ->assertStatus(409)
            ->assertJsonPath('code', 'only_completed');

        $this->assertSame(0, (int) WalletTransaction::query()->where('user_id', $kid->id)->sum('amount'));
    }

    public function test_recompleted_goal_is_not_reported_as_another_first_family_completion(): void
    {
        $family = Family::query()->create(['name' => 'Historical Win Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'created_by' => $kid->id,
            'approved_by' => $parent->id,
            'approved_at' => now(),
            'completed_at' => now(),
            'title' => 'Practice reading',
            'target_lemo' => 5,
            'progress_lemo' => 5,
            'status' => Goal::STATUS_COMPLETED,
        ]);

        WalletTransaction::query()->create([
            'user_id' => $kid->id,
            'amount' => 5,
            'reason' => 'Goal completion: Practice reading',
            'created_by' => $kid->id,
            'meta' => [
                'goal_id' => $goal->id,
                'type' => 'goal_completion',
            ],
        ]);

        $this->actingAs($parent)
            ->postJson("/goals/{$goal->id}/reopen-web")
            ->assertOk();

        $this->actingAs($kid)
            ->postJson("/goals/{$goal->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('is_first_family_completion', false);
    }

    public function test_kid_cannot_reopen_completed_goal(): void
    {
        $family = Family::query()->create(['name' => 'Goal Reopen Guard Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'created_by' => $kid->id,
            'approved_by' => $parent->id,
            'approved_at' => now(),
            'completed_at' => now(),
            'title' => 'Practice piano',
            'target_lemo' => 4,
            'progress_lemo' => 4,
            'status' => Goal::STATUS_COMPLETED,
        ]);

        WalletTransaction::query()->create([
            'user_id' => $kid->id,
            'amount' => 4,
            'reason' => 'Goal completion: Practice piano',
            'created_by' => $kid->id,
            'meta' => [
                'goal_id' => $goal->id,
                'type' => 'goal_completion',
            ],
        ]);

        $this->actingAs($kid)
            ->postJson("/goals/{$goal->id}/reopen-web")
            ->assertForbidden();

        $goal->refresh();
        $this->assertSame(Goal::STATUS_COMPLETED, $goal->status);
        $this->assertSame(4, (int) WalletTransaction::query()->where('user_id', $kid->id)->sum('amount'));
    }
}
