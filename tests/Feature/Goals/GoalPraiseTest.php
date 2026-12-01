<?php

namespace Tests\Feature\Goals;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Services\FirebasePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class GoalPraiseTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_praise_completed_goal_once_and_child_sees_activity(): void
    {
        $family = Family::query()->create(['name' => 'Praise Family']);
        $parent = User::factory()->create([
            'name' => 'Parent',
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $kid = User::factory()->create([
            'name' => 'Kid',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'created_by' => $parent->id,
            'approved_by' => $parent->id,
            'title' => 'Read a chapter',
            'target_lemo' => 5,
            'progress_lemo' => 5,
            'status' => Goal::STATUS_COMPLETED,
            'approved_at' => now()->subDay(),
            'completed_at' => now()->subMinute(),
        ]);

        $this->mock(FirebasePushService::class, function (MockInterface $mock) use ($parent, $kid, $goal): void {
            $mock->shouldReceive('sendGoalPraise')
                ->once()
                ->withArgs(fn (User $recipient, User $sender, Goal $praisedGoal): bool => $recipient->is($kid)
                    && $sender->is($parent)
                    && $praisedGoal->is($goal));
        });

        $this->actingAs($parent)
            ->postJson("/goals/{$goal->id}/praise-web")
            ->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('message_key', 'great_job');

        $this->actingAs($parent)
            ->postJson("/goals/{$goal->id}/praise-web")
            ->assertOk()
            ->assertJsonPath('created', false);

        $this->assertDatabaseCount('goal_praises', 1);
        $this->assertDatabaseHas('goal_praises', [
            'family_id' => $family->id,
            'parent_id' => $parent->id,
            'child_id' => $kid->id,
            'goal_id' => $goal->id,
            'message_key' => 'great_job',
        ]);

        $activities = collect($this->actingAs($kid)
            ->getJson('/activity-feed')
            ->assertOk()
            ->json('activities'));
        $praise = $activities->firstWhere('type', 'goal_praised');

        $this->assertNotNull($praise);
        $this->assertNotEmpty($praise['id'] ?? null);
        $this->assertSame($parent->id, data_get($praise, 'user.id'));
        $this->assertSame($kid->id, data_get($praise, 'data.kid_id'));
        $this->assertSame($goal->id, data_get($praise, 'data.goal_id'));
    }

    public function test_kid_and_other_family_parent_cannot_praise_goal(): void
    {
        $family = Family::query()->create(['name' => 'Praise Family']);
        $otherFamily = Family::query()->create(['name' => 'Other Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $otherParent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $otherFamily->id,
            'onboarding_completed_at' => now(),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'created_by' => $parent->id,
            'title' => 'Tidy desk',
            'target_lemo' => 3,
            'progress_lemo' => 3,
            'status' => Goal::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);

        $this->actingAs($kid)
            ->postJson("/goals/{$goal->id}/praise-web")
            ->assertForbidden();

        $this->actingAs($otherParent)
            ->postJson("/goals/{$goal->id}/praise-web")
            ->assertForbidden();

        $this->assertDatabaseCount('goal_praises', 0);
    }
}
