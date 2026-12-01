<?php

namespace Tests\Feature\Api;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AwardRedemptionsAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_kid_cannot_redeem_award_from_other_family(): void
    {
        $familyA = Family::query()->create(['name' => 'Family A Awards']);
        $familyB = Family::query()->create(['name' => 'Family B Awards']);

        $kidA = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyA->id,
        ]);

        $parentB = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyB->id,
        ]);

        $awardB = Award::query()->create([
            'family_id' => $familyB->id,
            'title' => 'Family B award',
            'price_lemo' => 5,
            'created_by' => $parentB->id,
        ]);

        Sanctum::actingAs($kidA);

        $this->postJson("/api/v1/awards/{$awardB->id}/redeem")
            ->assertStatus(403);
    }

    public function test_parent_cannot_redeem_award(): void
    {
        $family = Family::query()->create(['name' => 'Parent Redeem Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);

        $award = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Any award',
            'price_lemo' => 4,
            'created_by' => $parent->id,
        ]);

        Sanctum::actingAs($parent);

        $this->postJson("/api/v1/awards/{$award->id}/redeem")
            ->assertStatus(403);
    }

    public function test_parent_cannot_approve_redemption_from_other_family(): void
    {
        $familyA = Family::query()->create(['name' => 'Family A Approval']);
        $familyB = Family::query()->create(['name' => 'Family B Approval']);

        $parentA = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyA->id,
            'onboarding_completed_at' => now(),
        ]);

        $parentB = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyB->id,
            'onboarding_completed_at' => now(),
        ]);

        $kidB = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyB->id,
        ]);

        $awardB = Award::query()->create([
            'family_id' => $familyB->id,
            'title' => 'Family B reward',
            'price_lemo' => 8,
            'created_by' => $parentB->id,
        ]);

        $redemptionB = AwardRedemption::query()->create([
            'award_id' => $awardB->id,
            'child_id' => $kidB->id,
            'family_id' => $familyB->id,
            'status' => 'pending',
        ]);

        $this->actingAs($parentA)
            ->postJson("/awards/redemptions/{$redemptionB->id}/approve-web")
            ->assertStatus(403);
    }

    public function test_kid_cannot_access_parent_redemption_approval_route(): void
    {
        $family = Family::query()->create(['name' => 'Kid Approval Guard Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $award = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Reward',
            'price_lemo' => 3,
            'created_by' => $parent->id,
        ]);

        $redemption = AwardRedemption::query()->create([
            'award_id' => $award->id,
            'child_id' => $kid->id,
            'family_id' => $family->id,
            'status' => 'pending',
        ]);

        $this->actingAs($kid)
            ->post("/awards/redemptions/{$redemption->id}/approve-web")
            ->assertRedirect('/goals');
    }
}
