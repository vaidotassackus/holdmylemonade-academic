<?php

namespace Tests\Feature\Awards;

use App\Models\Award;
use App\Models\AwardSavingGoal;
use App\Models\Family;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AwardRedemptionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_kid_can_set_award_saving_goal_and_shop_returns_progress(): void
    {
        $family = Family::query()->create(['name' => 'Award Saving Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        WalletTransaction::query()->create([
            'user_id' => $kid->id,
            'amount' => 4,
            'reason' => 'seed_balance',
        ]);

        $award = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Museum trip',
            'price_lemo' => 10,
            'created_by' => $parent->id,
        ]);

        $this->actingAs($kid)
            ->postJson("/awards/{$award->id}/saving-goal-web")
            ->assertOk()
            ->assertJsonPath('saving_goal.award_id', $award->id)
            ->assertJsonPath('saving_goal.title', 'Museum trip')
            ->assertJsonPath('saving_goal.remaining_lemo', 6)
            ->assertJsonPath('saving_goal.progress', 40);

        $this->assertDatabaseHas('award_saving_goals', [
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'award_id' => $award->id,
        ]);

        $this->actingAs($kid)
            ->getJson('/awards/shop-web')
            ->assertOk()
            ->assertJsonPath('saving_goal.award_id', $award->id)
            ->assertJsonPath('saving_goal.remaining_lemo', 6)
            ->assertJsonFragment([
                'title' => 'Museum trip',
                'price_lemo' => 10,
            ]);
    }

    public function test_redeeming_award_debits_wallet_once_and_blocks_duplicate_redeem(): void
    {
        Notification::fake();

        $family = Family::query()->create(['name' => 'Awards Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        WalletTransaction::query()->create([
            'user_id' => $kid->id,
            'amount' => 20,
            'reason' => 'seed_balance',
        ]);

        $award = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Cinema evening',
            'price_lemo' => 7,
            'created_by' => $parent->id,
        ]);

        AwardSavingGoal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'award_id' => $award->id,
        ]);

        $redeemResponse = $this->actingAs($kid)
            ->postJson("/awards/{$award->id}/redeem-web");

        $redeemResponse->assertOk()
            ->assertJsonPath('balance', 13)
            ->assertJsonPath('redemption.status', 'pending');

        $redemptionId = (int) $redeemResponse->json('redemption.id');
        $this->assertDatabaseHas('award_redemptions', [
            'id' => $redemptionId,
            'child_id' => $kid->id,
            'family_id' => $family->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('award_saving_goals', [
            'child_id' => $kid->id,
            'award_id' => $award->id,
        ]);

        $balanceAfterFirstRedeem = (int) WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->sum('amount');
        $transactionCountAfterFirstRedeem = WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->count();

        $secondRedeemResponse = $this->actingAs($kid)
            ->postJson("/awards/{$award->id}/redeem-web");

        if (Schema::hasColumn('awards', 'consumed_at')) {
            $secondRedeemResponse->assertStatus(422);
        } else {
            $secondRedeemResponse->assertNotFound();
        }

        $this->assertSame($balanceAfterFirstRedeem, (int) WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->sum('amount'));
        $this->assertSame($transactionCountAfterFirstRedeem, WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->count());
    }

    public function test_redemption_can_be_approved_once_and_rejected_once_with_single_refund(): void
    {
        Notification::fake();

        $family = Family::query()->create(['name' => 'Awards Status Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        WalletTransaction::query()->create([
            'user_id' => $kid->id,
            'amount' => 20,
            'reason' => 'seed_balance',
        ]);

        $awardForApprove = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Board game',
            'price_lemo' => 6,
            'created_by' => $parent->id,
        ]);

        $approveRedemptionId = (int) $this->actingAs($kid)
            ->postJson("/awards/{$awardForApprove->id}/redeem-web")
            ->assertOk()
            ->json('redemption.id');

        $this->actingAs($parent)
            ->postJson("/awards/redemptions/{$approveRedemptionId}/approve-web")
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $this->actingAs($parent)
            ->postJson("/awards/redemptions/{$approveRedemptionId}/approve-web")
            ->assertStatus(422);

        $this->assertDatabaseHas('award_redemptions', [
            'id' => $approveRedemptionId,
            'status' => 'approved',
        ]);

        $awardForReject = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Ice cream',
            'price_lemo' => 5,
            'created_by' => $parent->id,
        ]);

        $rejectRedemptionId = (int) $this->actingAs($kid)
            ->postJson("/awards/{$awardForReject->id}/redeem-web")
            ->assertOk()
            ->json('redemption.id');

        $balanceBeforeReject = (int) WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->sum('amount');

        $this->actingAs($parent)
            ->postJson("/awards/redemptions/{$rejectRedemptionId}/reject-web", [
                'rejection_reason_code' => 'choose_another',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('rejection_reason_code', 'choose_another');

        $this->assertDatabaseHas('award_redemptions', [
            'id' => $rejectRedemptionId,
            'status' => 'rejected',
            'rejection_reason_code' => 'choose_another',
        ]);

        $activity = collect($this->actingAs($kid)
            ->getJson('/activity-feed')
            ->assertOk()
            ->json('activities'))
            ->firstWhere('type', 'award_rejected');

        $this->assertNotNull($activity);
        $this->assertNotEmpty($activity['id'] ?? null);
        $this->assertSame($rejectRedemptionId, data_get($activity, 'data.redemption_id'));
        $this->assertSame('choose_another', data_get($activity, 'data.rejection_reason_code'));

        $balanceAfterReject = (int) WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->sum('amount');
        $this->assertSame($balanceBeforeReject + 5, $balanceAfterReject);

        $this->actingAs($parent)
            ->postJson("/awards/redemptions/{$rejectRedemptionId}/reject-web")
            ->assertStatus(422);

        $this->assertSame($balanceAfterReject, (int) WalletTransaction::query()
            ->where('user_id', $kid->id)
            ->sum('amount'));
    }
}
