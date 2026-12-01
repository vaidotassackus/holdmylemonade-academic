<?php

namespace Tests\Feature\Activity;

use App\Models\AchievementBadge;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityFeedIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_feed_includes_only_same_family_kids_events(): void
    {
        $familyA = Family::query()->create(['name' => 'Activity A']);
        $familyB = Family::query()->create(['name' => 'Activity B']);

        $parentA = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyA->id,
            'onboarding_completed_at' => now(),
        ]);

        $kidA = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyA->id,
            'name' => 'Kid A',
        ]);

        $kidB = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyB->id,
            'name' => 'Kid B',
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kidA->id,
            'badge_type' => AchievementBadge::TYPE_GOALS_COMPLETED,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now(),
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kidB->id,
            'badge_type' => AchievementBadge::TYPE_GOALS_COMPLETED,
            'badge_tier' => 2,
            'threshold' => 10,
            'earned_at' => now(),
        ]);

        $response = $this->actingAs($parentA)->getJson('/activity-feed');
        $response->assertOk();

        $activities = collect($response->json('activities'));
        $kidIds = $activities
            ->map(fn (array $activity) => data_get($activity, 'user.id'))
            ->filter()
            ->unique()
            ->values();

        $this->assertTrue($kidIds->contains($kidA->id));
        $this->assertFalse($kidIds->contains($kidB->id));
    }

    public function test_activity_feed_includes_parent_goal_reopen_events(): void
    {
        $familyA = Family::query()->create(['name' => 'Activity Reopen A']);
        $familyB = Family::query()->create(['name' => 'Activity Reopen B']);

        $parentA = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyA->id,
            'name' => 'Parent A',
            'onboarding_completed_at' => now(),
        ]);

        $kidA = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyA->id,
            'name' => 'Kid A',
        ]);

        $parentB = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyB->id,
            'name' => 'Parent B',
            'onboarding_completed_at' => now(),
        ]);

        $kidB = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyB->id,
            'name' => 'Kid B',
        ]);

        $goalA = Goal::query()->create([
            'family_id' => $familyA->id,
            'child_id' => $kidA->id,
            'created_by' => $kidA->id,
            'approved_by' => $parentA->id,
            'approved_at' => now()->subMinutes(20),
            'title' => 'Practice reading',
            'target_lemo' => 5,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_ACTIVE,
        ]);

        $goalB = Goal::query()->create([
            'family_id' => $familyB->id,
            'child_id' => $kidB->id,
            'created_by' => $kidB->id,
            'approved_by' => $parentB->id,
            'approved_at' => now()->subMinutes(20),
            'title' => 'Other family goal',
            'target_lemo' => 9,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_ACTIVE,
        ]);

        $reopenedAt = now()->subMinute();

        WalletTransaction::query()->create([
            'user_id' => $kidA->id,
            'amount' => -5,
            'reason' => 'Goal completion reversed: Practice reading',
            'created_by' => $parentA->id,
            'created_at' => $reopenedAt,
            'updated_at' => $reopenedAt,
            'meta' => [
                'goal_id' => $goalA->id,
                'type' => 'goal_completion_reversal',
            ],
        ]);

        WalletTransaction::query()->create([
            'user_id' => $kidA->id,
            'amount' => -2,
            'reason' => 'Streak bonus reversed: Practice reading',
            'created_by' => $parentA->id,
            'created_at' => $reopenedAt->copy()->addSecond(),
            'updated_at' => $reopenedAt->copy()->addSecond(),
            'meta' => [
                'goal_id' => $goalA->id,
                'type' => 'streak_bonus_reversal',
            ],
        ]);

        WalletTransaction::query()->create([
            'user_id' => $kidB->id,
            'amount' => -9,
            'reason' => 'Goal completion reversed: Other family goal',
            'created_by' => $parentB->id,
            'created_at' => $reopenedAt,
            'updated_at' => $reopenedAt,
            'meta' => [
                'goal_id' => $goalB->id,
                'type' => 'goal_completion_reversal',
            ],
        ]);

        $response = $this->actingAs($parentA)->getJson('/activity-feed');
        $response->assertOk();

        $reopenActivities = collect($response->json('activities'))
            ->filter(fn (array $activity) => ($activity['type'] ?? null) === 'goal_reopened')
            ->values();

        $this->assertCount(1, $reopenActivities);

        $activity = $reopenActivities->first();
        $this->assertSame($parentA->id, data_get($activity, 'user.id'));
        $this->assertSame('Parent A', data_get($activity, 'user.name'));
        $this->assertSame($goalA->id, data_get($activity, 'data.goal_id'));
        $this->assertSame('Practice reading', data_get($activity, 'data.goal_title'));
        $this->assertSame('Kid A', data_get($activity, 'data.kid_name'));
        $this->assertSame(7, data_get($activity, 'data.lemo_amount'));
    }
}
