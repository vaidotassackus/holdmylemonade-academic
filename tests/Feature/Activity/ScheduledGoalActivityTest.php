<?php

namespace Tests\Feature\Activity;

use App\Models\Family;
use App\Models\Goal;
use App\Models\ScheduledGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduledGoalActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduled_goal_activation_is_not_reported_as_parent_approval(): void
    {
        $family = Family::query()->create(['name' => 'Scheduled Activity']);
        $family->premiumSubscriptions()->create([
            'status' => 'active',
            'started_at' => now(),
        ]);

        $parent = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'parent',
            'name' => 'Parent',
            'last_seen_at' => now(),
        ]);
        $kid = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'kid',
            'name' => 'Kid',
        ]);

        $scheduledGoal = ScheduledGoal::query()->create([
            'family_id' => $family->id,
            'user_id' => $parent->id,
            'child_id' => $kid->id,
            'title' => 'Pack school bag',
            'target_lemo' => 5,
            'frequency' => 'daily',
            'is_active' => true,
            'next_generation_date' => today(),
        ]);

        $this->artisan('scheduled-goals:process')->assertSuccessful();

        $goal = Goal::query()->where('title', 'Pack school bag')->sole();
        $this->assertSame(Goal::ORIGIN_SCHEDULED, $goal->origin);
        $this->assertSame($scheduledGoal->id, $goal->scheduled_goal_id);
        $this->assertSame($parent->id, $goal->approved_by);

        $response = $this->actingAs($kid)->getJson('/activity-feed')->assertOk();
        $goalActivities = collect($response->json('activities'))
            ->where('data.goal_id', $goal->id)
            ->values();

        $this->assertCount(1, $goalActivities);
        $this->assertSame('scheduled_goal_started', $goalActivities->first()['type']);
        $this->assertSame($kid->id, data_get($goalActivities->first(), 'user.id'));
        $this->assertSame($scheduledGoal->id, data_get($goalActivities->first(), 'data.scheduled_goal_id'));
        $this->assertFalse($goalActivities->contains(fn (array $activity) => $activity['type'] === 'goal_approved'));
    }

    public function test_manually_approved_goal_keeps_parent_approval_activity(): void
    {
        $family = Family::query()->create(['name' => 'Manual Activity']);
        $parent = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'parent',
            'name' => 'Parent',
        ]);
        $kid = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'kid',
            'name' => 'Kid',
        ]);

        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'created_by' => $kid->id,
            'approved_by' => $parent->id,
            'approved_at' => now(),
            'title' => 'Read a chapter',
            'target_lemo' => 5,
            'status' => Goal::STATUS_ACTIVE,
        ]);

        $response = $this->actingAs($kid)->getJson('/activity-feed')->assertOk();
        $activity = collect($response->json('activities'))
            ->first(fn (array $activity) => data_get($activity, 'data.goal_id') === $goal->id);

        $this->assertNotNull($activity);
        $this->assertSame('goal_approved', $activity['type']);
        $this->assertSame($parent->id, data_get($activity, 'user.id'));
    }
}
