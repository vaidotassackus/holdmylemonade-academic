<?php

namespace Tests\Unit;

use App\Models\AchievementBadge;
use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\Streak;
use App\Models\User;
use App\Services\AchievementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AchievementServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_all_badges_does_not_award_perfect_week_badges_anymore(): void
    {
        $family = Family::query()->create(['name' => 'Achievements Family']);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'notification_prefs' => ['push_enabled' => false],
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Completed goal',
            'target_lemo' => 1,
            'progress_lemo' => 1,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $kid->id,
            'completed_at' => now(),
        ]);

        Streak::query()->create([
            'user_id' => $kid->id,
            'current_streak' => 28,
            'longest_streak' => 28,
            'last_completion_date' => now()->toDateString(),
        ]);

        $service = app(AchievementService::class);
        $newBadges = $service->checkAllBadges($kid);

        $this->assertNotEmpty($newBadges);
        $this->assertFalse(collect($newBadges)->pluck('badge_type')->contains(AchievementBadge::TYPE_PERFECT_WEEK));
        $this->assertDatabaseMissing('achievement_badges', [
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_PERFECT_WEEK,
        ]);
        $this->assertDatabaseHas('achievement_badges', [
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_GOALS_COMPLETED,
            'badge_tier' => 1,
        ]);
    }

    public function test_badges_and_progress_output_does_not_include_perfect_week_type(): void
    {
        $kid = User::factory()->create([
            'role' => 'kid',
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_PERFECT_WEEK,
            'badge_tier' => 1,
            'threshold' => 1,
            'earned_at' => now(),
        ]);

        AchievementBadge::query()->create([
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_LEMO_EARNED,
            'badge_tier' => 1,
            'threshold' => 100,
            'earned_at' => now(),
        ]);

        $service = app(AchievementService::class);
        $visibleBadges = $service->getBadgesForUser($kid);
        $progress = $service->getBadgeProgress($kid);

        $this->assertFalse($visibleBadges->pluck('badge_type')->contains(AchievementBadge::TYPE_PERFECT_WEEK));
        $this->assertArrayNotHasKey(AchievementBadge::TYPE_PERFECT_WEEK, $progress);
    }

    public function test_weekly_streak_badges_are_awarded_for_consecutive_active_weeks(): void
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

            $service = app(AchievementService::class);
            $newBadges = collect($service->checkAllBadges($kid));

            $this->assertSame([1, 2], $newBadges
                ->where('badge_type', AchievementBadge::TYPE_WEEKLY_STREAK)
                ->pluck('badge_tier')
                ->sort()
                ->values()
                ->all());
            $this->assertDatabaseHas('achievement_badges', [
                'user_id' => $kid->id,
                'badge_type' => AchievementBadge::TYPE_WEEKLY_STREAK,
                'badge_tier' => 2,
                'threshold' => 4,
            ]);

            $progress = $service->getBadgeProgress($kid)[AchievementBadge::TYPE_WEEKLY_STREAK];
            $this->assertSame(4, $progress['current']);
            $this->assertSame(12, $progress['nextThreshold']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
