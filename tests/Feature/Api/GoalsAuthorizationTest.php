<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GoalsAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_kid_cannot_approve_goal(): void
    {
        $family = Family::query()->create(['name' => 'Goals Auth Family']);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Pending goal',
            'target_lemo' => 3,
            'status' => Goal::STATUS_PENDING,
            'created_by' => $kid->id,
        ]);

        Sanctum::actingAs($kid);

        $this->postJson("/api/v1/goals/{$goal->id}/approve")
            ->assertStatus(403)
            ->assertJsonPath('code', 'parent_only');
    }

    public function test_parent_cannot_approve_goal_from_another_family(): void
    {
        $familyA = Family::query()->create(['name' => 'Family A']);
        $familyB = Family::query()->create(['name' => 'Family B']);

        $parentA = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyA->id,
        ]);

        $kidB = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyB->id,
        ]);

        $goalB = Goal::query()->create([
            'family_id' => $familyB->id,
            'child_id' => $kidB->id,
            'title' => 'Family B goal',
            'target_lemo' => 4,
            'status' => Goal::STATUS_PENDING,
            'created_by' => $kidB->id,
        ]);

        Sanctum::actingAs($parentA);

        $this->postJson("/api/v1/goals/{$goalB->id}/approve")
            ->assertStatus(403)
            ->assertJsonPath('code', 'wrong_family');
    }

    public function test_kid_cannot_complete_other_kids_goal(): void
    {
        $family = Family::query()->create(['name' => 'Family Complete Auth']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);

        $kidA = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $kidB = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kidB->id,
            'title' => 'Kid B active goal',
            'target_lemo' => 5,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
            'approved_by' => $parent->id,
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($kidA);

        $this->postJson("/api/v1/goals/{$goal->id}/complete")
            ->assertStatus(403)
            ->assertJsonPath('code', 'complete_forbidden');
    }

    public function test_parent_cannot_complete_goal_from_another_family(): void
    {
        $familyA = Family::query()->create(['name' => 'Family A Complete']);
        $familyB = Family::query()->create(['name' => 'Family B Complete']);

        $parentA = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyA->id,
        ]);

        $parentB = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyB->id,
        ]);

        $kidB = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyB->id,
        ]);

        $goalB = Goal::query()->create([
            'family_id' => $familyB->id,
            'child_id' => $kidB->id,
            'title' => 'Family B active goal',
            'target_lemo' => 6,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parentB->id,
            'approved_by' => $parentB->id,
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($parentA);

        $this->postJson("/api/v1/goals/{$goalB->id}/complete")
            ->assertStatus(403)
            ->assertJsonPath('code', 'complete_forbidden');
    }
}
