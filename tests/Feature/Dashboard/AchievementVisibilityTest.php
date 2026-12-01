<?php

namespace Tests\Feature\Dashboard;

use App\Models\AchievementBadge;
use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AchievementVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_badges_endpoint_hides_perfect_week_achievement_and_progress_key(): void
    {
        $family = Family::query()->create(['name' => 'Badges Family']);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_PERFECT_WEEK,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now()->subMinute(),
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_GOALS_COMPLETED,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now(),
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_WEEKLY_STREAK,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now(),
        ]);

        $response = $this->actingAs($kid)->getJson('/badges/all-web');

        $response->assertOk();

        $achievementTypes = collect($response->json('achievement_badges'))
            ->pluck('badge_type');

        $this->assertTrue($achievementTypes->contains(AchievementBadge::TYPE_GOALS_COMPLETED));
        $this->assertTrue($achievementTypes->contains(AchievementBadge::TYPE_WEEKLY_STREAK));
        $this->assertFalse($achievementTypes->contains(AchievementBadge::TYPE_PERFECT_WEEK));

        $progress = $response->json('progress');
        $this->assertIsArray($progress);
        $this->assertArrayHasKey(AchievementBadge::TYPE_WEEKLY_STREAK, $progress);
        $this->assertArrayNotHasKey(AchievementBadge::TYPE_PERFECT_WEEK, $progress);
    }

    public function test_activity_feed_hides_perfect_week_achievement_events(): void
    {
        $family = Family::query()->create(['name' => 'Activity Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_PERFECT_WEEK,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now()->subMinute(),
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_GOALS_COMPLETED,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now(),
        ]);

        $response = $this->actingAs($parent)->getJson('/activity-feed');

        $response->assertOk();

        $achievementBadgeTypes = collect($response->json('activities'))
            ->filter(fn (array $activity) => ($activity['type'] ?? null) === 'badge_earned')
            ->filter(fn (array $activity) => data_get($activity, 'data.badge_kind') === 'achievement')
            ->map(fn (array $activity) => data_get($activity, 'data.badge_type'))
            ->values();

        $this->assertTrue($achievementBadgeTypes->contains(AchievementBadge::TYPE_GOALS_COMPLETED));
        $this->assertFalse($achievementBadgeTypes->contains(AchievementBadge::TYPE_PERFECT_WEEK));
    }

    public function test_badges_endpoint_backfills_weekly_streak_badges_from_existing_history(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-26 12:00:00', 'UTC'));

        try {
            $kid = User::factory()->create([
                'role' => 'kid',
                'timezone' => 'UTC',
                'notification_prefs' => ['push_enabled' => false],
            ]);

            foreach (['2026-08-03', '2026-08-10', '2026-08-17', '2026-08-24'] as $date) {
                DailyCompletion::query()->create([
                    'user_id' => $kid->id,
                    'completion_date' => $date,
                    'goals_completed' => 1,
                ]);
            }

            $response = $this->actingAs($kid)->getJson('/badges/all-web');

            $response
                ->assertOk()
                ->assertJsonPath('progress.weekly_streak.current', 4)
                ->assertJsonPath('progress.weekly_streak.nextThreshold', 12);

            $weeklyTiers = collect($response->json('achievement_badges'))
                ->where('badge_type', AchievementBadge::TYPE_WEEKLY_STREAK)
                ->pluck('badge_tier')
                ->sort()
                ->values()
                ->all();

            $this->assertSame([1, 2], $weeklyTiers);
        } finally {
            Carbon::setTestNow();
        }
    }
}
