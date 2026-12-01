<?php

namespace Tests\Feature\Goals;

use App\Models\Family;
use App\Models\Goal;
use App\Models\GoalPraise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GoalListWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_goal_list_returns_child_totals_for_paginated_cards(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = str_replace(['`', '"'], '', strtolower($query->sql));
        });

        $family = Family::query()->create(['name' => 'Goal List Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $vilma = User::factory()->create([
            'name' => 'Vilma',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $ona = User::factory()->create([
            'name' => 'Ona',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        for ($i = 1; $i <= 13; $i++) {
            Goal::query()->create([
                'family_id' => $family->id,
                'child_id' => $vilma->id,
                'created_by' => $parent->id,
                'approved_by' => $parent->id,
                'approved_at' => now(),
                'title' => "Vilma goal {$i}",
                'target_lemo' => 1,
                'progress_lemo' => 0,
                'status' => Goal::STATUS_ACTIVE,
                'created_at' => now()->addSeconds($i),
                'updated_at' => now()->addSeconds($i),
            ]);
        }

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $ona->id,
            'created_by' => $parent->id,
            'approved_by' => $parent->id,
            'approved_at' => now(),
            'title' => 'Ona newest goal',
            'target_lemo' => 1,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_ACTIVE,
            'created_at' => now()->addSeconds(100),
            'updated_at' => now()->addSeconds(100),
        ]);

        $this->actingAs($parent)
            ->getJson('/goals/list-web?paginate=1&tab=active&page=1&per_page=12')
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('meta.total', 14)
            ->assertJsonPath("child_counts.{$vilma->id}", 13)
            ->assertJsonPath("child_counts.{$ona->id}", 1);

        $this->actingAs($parent)
            ->getJson("/goals/list-web?paginate=1&tab=active&child_id={$vilma->id}&page=1&per_page=12")
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('meta.total', 13)
            ->assertJsonPath("child_counts.{$vilma->id}", 13)
            ->assertJsonPath("child_counts.{$ona->id}", 1)
            ->assertJsonMissing(['child_id' => $ona->id]);

        $childCountQueries = array_filter(
            $queries,
            fn (string $query): bool => str_contains($query, 'group by child_id'),
        );

        $this->assertNotEmpty($childCountQueries);
        foreach ($childCountQueries as $query) {
            $this->assertStringNotContainsString('praised_by_viewer', $query);
            $this->assertStringNotContainsString('goals.*', $query);
        }
    }

    public function test_completed_goal_list_returns_praise_state_for_current_parent_only(): void
    {
        $family = Family::query()->create(['name' => 'Praise State Family']);

        $firstParent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $secondParent = User::factory()->create([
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
            'created_by' => $firstParent->id,
            'approved_by' => $firstParent->id,
            'approved_at' => now()->subDay(),
            'title' => 'Completed family goal',
            'target_lemo' => 3,
            'progress_lemo' => 3,
            'status' => Goal::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        GoalPraise::query()->create([
            'family_id' => $family->id,
            'parent_id' => $firstParent->id,
            'child_id' => $kid->id,
            'goal_id' => $goal->id,
            'message_key' => 'great_job',
        ]);

        $this->actingAs($firstParent)
            ->getJson('/goals/list-web?paginate=1&tab=completed')
            ->assertOk()
            ->assertJsonPath('data.0.id', $goal->id)
            ->assertJsonPath('data.0.praised_by_viewer', true);

        $this->actingAs($secondParent)
            ->getJson('/goals/list-web?paginate=1&tab=completed')
            ->assertOk()
            ->assertJsonPath('data.0.id', $goal->id)
            ->assertJsonPath('data.0.praised_by_viewer', false);
    }
}
