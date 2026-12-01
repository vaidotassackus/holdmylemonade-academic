<?php

namespace Tests\Feature\Awards;

use App\Models\Award;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AwardAudienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_target_an_award_and_see_per_child_reachability(): void
    {
        [$family, $parent, $kidA, $kidB] = $this->familyWithTwoKids();

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kidA->id,
            'title' => 'Small goal',
            'target_lemo' => 5,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
        ]);
        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kidB->id,
            'title' => 'Large goal',
            'target_lemo' => 15,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
        ]);
        WalletTransaction::query()->create([
            'user_id' => $kidA->id,
            'amount' => 7,
            'reason' => 'seed_balance',
        ]);

        $create = $this->actingAs($parent)->postJson('/awards/create-web', [
            'title' => 'Cinema',
            'price_lemo' => 22,
            'child_ids' => [$kidA->id],
        ]);

        $create->assertCreated()
            ->assertJsonPath('recipients.0.id', $kidA->id);

        $awardId = (int) $create->json('id');

        $this->assertDatabaseHas('award_recipients', [
            'award_id' => $awardId,
            'child_id' => $kidA->id,
        ]);

        $this->actingAs($parent)
            ->getJson('/awards/list-web')
            ->assertOk()
            ->assertJsonPath('typical_goal_lemo', 10)
            ->assertJsonPath('awards.0.audience', 'selected')
            ->assertJsonPath('awards.0.recipient_ids.0', $kidA->id)
            ->assertJsonPath('awards.0.reachability.0.child_id', $kidA->id)
            ->assertJsonPath('awards.0.reachability.0.remaining_lemo', 15)
            ->assertJsonPath('awards.0.reachability.0.estimated_goals', 2)
            ->assertJsonPath('awards.0.economy_status', 'near');
    }

    public function test_targeted_award_is_hidden_and_blocked_for_other_children(): void
    {
        [$family, $parent, $kidA, $kidB] = $this->familyWithTwoKids();

        WalletTransaction::query()->create([
            'user_id' => $kidB->id,
            'amount' => 100,
            'reason' => 'seed_balance',
        ]);

        $award = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Only for A',
            'price_lemo' => 10,
            'created_by' => $parent->id,
        ]);
        $award->recipients()->sync([$kidA->id]);

        $this->actingAs($kidA)
            ->getJson('/awards/shop-web')
            ->assertOk()
            ->assertJsonCount(1, 'awards');

        $this->actingAs($kidB)
            ->getJson('/awards/shop-web')
            ->assertOk()
            ->assertJsonCount(0, 'awards');

        $this->actingAs($kidB)
            ->postJson("/awards/{$award->id}/saving-goal-web")
            ->assertNotFound();

        $this->actingAs($kidB)
            ->postJson("/awards/{$award->id}/redeem-web")
            ->assertNotFound();

        $this->assertSame(100, (int) WalletTransaction::query()
            ->where('user_id', $kidB->id)
            ->sum('amount'));
        $this->assertDatabaseMissing('award_redemptions', [
            'award_id' => $award->id,
            'child_id' => $kidB->id,
        ]);
    }

    public function test_empty_recipient_list_keeps_award_available_to_every_child(): void
    {
        [$family, $parent, $kidA, $kidB] = $this->familyWithTwoKids();

        Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Family reward',
            'price_lemo' => 10,
            'created_by' => $parent->id,
        ]);

        $this->actingAs($kidA)
            ->getJson('/awards/shop-web')
            ->assertJsonCount(1, 'awards');

        $this->actingAs($kidB)
            ->getJson('/awards/shop-web')
            ->assertJsonCount(1, 'awards');
    }

    public function test_parent_can_change_audience_but_not_select_a_child_from_another_family(): void
    {
        [$family, $parent, $kidA, $kidB] = $this->familyWithTwoKids();
        $otherFamily = Family::query()->create(['name' => 'Other Family']);
        $otherKid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $otherFamily->id,
        ]);

        $award = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Flexible reward',
            'price_lemo' => 10,
            'created_by' => $parent->id,
        ]);
        $award->recipients()->sync([$kidA->id]);

        $this->actingAs($parent)
            ->putJson("/awards/{$award->id}/update-web", [
                'title' => 'Flexible reward',
                'price_lemo' => 10,
                'child_ids' => [$kidB->id],
            ])
            ->assertOk()
            ->assertJsonPath('recipients.0.id', $kidB->id);

        $this->assertDatabaseMissing('award_recipients', [
            'award_id' => $award->id,
            'child_id' => $kidA->id,
        ]);
        $this->assertDatabaseHas('award_recipients', [
            'award_id' => $award->id,
            'child_id' => $kidB->id,
        ]);

        $this->actingAs($parent)
            ->putJson("/awards/{$award->id}/update-web", [
                'title' => 'Renamed reward',
                'price_lemo' => 12,
            ])
            ->assertOk();

        $this->assertDatabaseHas('award_recipients', [
            'award_id' => $award->id,
            'child_id' => $kidB->id,
        ]);

        $this->actingAs($parent)
            ->putJson("/awards/{$award->id}/update-web", [
                'title' => 'Flexible reward',
                'price_lemo' => 10,
                'child_ids' => [$otherKid->id],
            ])
            ->assertUnprocessable();
    }

    public function test_recurring_targeted_award_regenerates_for_the_same_child(): void
    {
        Notification::fake();
        [$family, $parent, $kidA, $kidB] = $this->familyWithTwoKids();
        $family->premiumSubscriptions()->create([
            'status' => 'active',
            'started_at' => now(),
        ]);
        WalletTransaction::query()->create([
            'user_id' => $kidA->id,
            'amount' => 50,
            'reason' => 'seed_balance',
        ]);

        $create = $this->actingAs($parent)->postJson('/awards/create-web', [
            'title' => 'Weekly movie',
            'price_lemo' => 10,
            'child_ids' => [$kidA->id],
            'recurring' => true,
        ]);

        $create->assertCreated();
        $awardId = (int) $create->json('id');
        $infinityAwardId = (int) $create->json('infinity_award_id');
        $this->assertGreaterThan(0, $infinityAwardId);

        $this->actingAs($kidA)
            ->postJson("/awards/{$awardId}/redeem-web")
            ->assertOk();

        $replacement = Award::query()
            ->where('infinity_award_id', $infinityAwardId)
            ->whereNull('consumed_at')
            ->where('id', '!=', $awardId)
            ->firstOrFail();

        $this->assertDatabaseHas('award_recipients', [
            'award_id' => $replacement->id,
            'child_id' => $kidA->id,
        ]);

        $this->actingAs($kidB)
            ->getJson('/awards/shop-web')
            ->assertOk()
            ->assertJsonCount(0, 'awards');
    }

    public function test_recurring_award_requires_premium(): void
    {
        [, $parent, $kidA] = $this->familyWithTwoKids();

        $this->actingAs($parent)
            ->postJson('/awards/create-web', [
                'title' => 'Weekly movie',
                'price_lemo' => 10,
                'child_ids' => [$kidA->id],
                'recurring' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('recurring');

        $this->assertDatabaseMissing('awards', [
            'title' => 'Weekly movie',
        ]);
    }

    public function test_deleting_recurring_award_disables_recurrence(): void
    {
        [$family, $parent, $kidA] = $this->familyWithTwoKids();
        $family->premiumSubscriptions()->create([
            'status' => 'active',
            'started_at' => now(),
        ]);

        $create = $this->actingAs($parent)->postJson('/awards/create-web', [
            'title' => 'Weekly movie',
            'price_lemo' => 10,
            'child_ids' => [$kidA->id],
            'recurring' => true,
        ])->assertCreated();

        $this->actingAs($parent)
            ->deleteJson('/awards/'.$create->json('id').'/delete-web')
            ->assertNoContent();

        $this->assertDatabaseHas('infinity_awards', [
            'id' => $create->json('infinity_award_id'),
            'is_active' => false,
        ]);
    }

    private function familyWithTwoKids(): array
    {
        $family = Family::query()->create(['name' => 'Audience Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $kidA = User::factory()->create([
            'name' => 'Adele',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $kidB = User::factory()->create([
            'name' => 'Ben',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        return [$family, $parent, $kidA, $kidB];
    }
}
