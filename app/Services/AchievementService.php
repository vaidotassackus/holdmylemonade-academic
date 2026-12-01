<?php

namespace App\Services;

use App\Models\AchievementBadge;
use App\Models\AwardRedemption;
use App\Models\DailyCompletion;
use App\Models\Goal;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AchievementService
{
    protected FirebasePushService $pushService;

    public function __construct(
        FirebasePushService $pushService,
        private WeeklyStreakService $weeklyStreakService,
    ) {
        $this->pushService = $pushService;
    }

    /**
     * Badge thresholds by type
     */
    protected const THRESHOLDS = [
        AchievementBadge::TYPE_LEMO_EARNED => [100, 500, 1000, 5000, 10000],
        AchievementBadge::TYPE_GOALS_COMPLETED => [1, 10, 50, 100, 500],
        AchievementBadge::TYPE_AWARDS_REDEEMED => [1, 5, 10, 25, 50],
        AchievementBadge::TYPE_PERFECT_WEEK => [1, 4, 12, 26, 52], // 1 week, 1 month, 3 months, 6 months, 1 year
        AchievementBadge::TYPE_WEEKLY_STREAK => [1, 4, 12, 26, 52],
        AchievementBadge::TYPE_UNSTOPPABLE => [DailyGoalMomentumService::GOALS_REQUIRED],
    ];

    /**
     * Check and award all applicable badges for a user.
     * Returns array of newly earned badges.
     */
    public function checkAllBadges(User $child): array
    {
        if ($child->role !== 'kid') {
            return [];
        }

        $newBadges = [];

        // Check each badge type
        $newBadges = array_merge($newBadges, $this->checkLemoEarnedBadges($child));
        $newBadges = array_merge($newBadges, $this->checkGoalsCompletedBadges($child));
        $newBadges = array_merge($newBadges, $this->checkAwardsRedeemedBadges($child));
        $newBadges = array_merge($newBadges, $this->checkWeeklyStreakBadges($child));

        return $newBadges;
    }

    /**
     * Check Lemo earned badges (total lemo ever earned, not current balance)
     */
    public function checkLemoEarnedBadges(User $child): array
    {
        $totalEarned = WalletTransaction::where('user_id', $child->id)
            ->where('amount', '>', 0)
            ->sum('amount');

        return $this->awardBadgesForThreshold(
            $child,
            AchievementBadge::TYPE_LEMO_EARNED,
            (int) $totalEarned
        );
    }

    /**
     * Check goals completed badges
     */
    public function checkGoalsCompletedBadges(User $child): array
    {
        $completedCount = Goal::where('child_id', $child->id)
            ->where('status', Goal::STATUS_COMPLETED)
            ->count();

        return $this->awardBadgesForThreshold(
            $child,
            AchievementBadge::TYPE_GOALS_COMPLETED,
            $completedCount
        );
    }

    /**
     * Check awards redeemed badges
     */
    public function checkAwardsRedeemedBadges(User $child): array
    {
        $redeemedCount = AwardRedemption::where('child_id', $child->id)->count();

        return $this->awardBadgesForThreshold(
            $child,
            AchievementBadge::TYPE_AWARDS_REDEEMED,
            $redeemedCount
        );
    }

    public function checkWeeklyStreakBadges(User $child, bool $notify = true): array
    {
        $longestWeeklyStreak = (int) ($this->weeklyStreakService->getData($child)['longest_streak'] ?? 0);

        return $this->awardBadgesForThreshold(
            $child,
            AchievementBadge::TYPE_WEEKLY_STREAK,
            $longestWeeklyStreak,
            $notify,
        );
    }

    public function backfillWeeklyStreakBadges(User $child): array
    {
        return $this->checkWeeklyStreakBadges($child, false);
    }

    /**
     * Check perfect week badges (7 consecutive days with at least one goal)
     */
    public function checkPerfectWeekBadges(User $child): array
    {
        $perfectWeeks = $this->countPerfectWeeks($child);

        return $this->awardBadgesForThreshold(
            $child,
            AchievementBadge::TYPE_PERFECT_WEEK,
            $perfectWeeks
        );
    }

    /**
     * Count the number of perfect weeks (7 consecutive days) achieved.
     * Uses the longest streak to determine perfect weeks, as it's more reliable
     * than re-counting from daily completions.
     */
    protected function countPerfectWeeks(User $child): int
    {
        // Get the longest streak from the streaks table
        $streak = \App\Models\Streak::where('user_id', $child->id)->first();
        $longestStreak = $streak?->longest_streak ?? 0;

        // If no streak record, fall back to counting from completions
        if ($longestStreak === 0) {
            $longestStreak = $this->calculateLongestConsecutiveRun($child);
        }

        // Each 7 consecutive days = 1 perfect week
        return (int) floor($longestStreak / 7);
    }

    /**
     * Calculate the longest consecutive run from daily completions
     */
    protected function calculateLongestConsecutiveRun(User $child): int
    {
        $completions = DailyCompletion::where('user_id', $child->id)
            ->orderBy('completion_date', 'asc')
            ->pluck('completion_date')
            ->map(fn ($d) => Carbon::parse($d)->startOfDay());

        if ($completions->isEmpty()) {
            return 0;
        }

        $longestRun = 1;
        $currentRun = 1;
        $prevDate = $completions->first();

        foreach ($completions->skip(1) as $date) {
            $diff = $prevDate->diffInDays($date);
            if ($diff === 1) {
                $currentRun++;
                $longestRun = max($longestRun, $currentRun);
            } elseif ($diff > 1) {
                $currentRun = 1;
            }
            // If diff === 0, same day, skip
            $prevDate = $date;
        }

        return $longestRun;
    }

    /**
     * Award badges for reaching thresholds.
     * Returns array of newly awarded badges.
     */
    protected function awardBadgesForThreshold(
        User $child,
        string $badgeType,
        int $currentValue,
        bool $notify = true,
    ): array {
        $newBadges = [];
        $thresholds = self::THRESHOLDS[$badgeType] ?? [];

        foreach ($thresholds as $tier => $threshold) {
            if ($currentValue >= $threshold) {
                $tierNumber = $tier + 1;

                // Check if badge already exists
                $exists = AchievementBadge::where('user_id', $child->id)
                    ->where('badge_type', $badgeType)
                    ->where('badge_tier', $tierNumber)
                    ->exists();

                if (! $exists) {
                    $badge = AchievementBadge::create([
                        'user_id' => $child->id,
                        'badge_type' => $badgeType,
                        'badge_tier' => $tierNumber,
                        'threshold' => $threshold,
                        'earned_at' => now(),
                    ]);
                    $newBadges[] = $badge;

                    // Send push notifications
                    if ($notify) {
                        $this->sendBadgeNotifications($child, $badgeType, $threshold);
                    }
                }
            }
        }

        return $newBadges;
    }

    /**
     * Get all achievement badges for a user
     */
    public function getBadgesForUser(User $child): Collection
    {
        if ($child->role !== 'kid') {
            return collect();
        }

        return AchievementBadge::query()
            ->visible()
            ->where('user_id', $child->id)
            ->orderBy('earned_at', 'desc')
            ->get();
    }

    /**
     * Get badge progress for a user (for UI display)
     */
    public function getBadgeProgress(User $child): array
    {
        if ($child->role !== 'kid') {
            return [];
        }

        $progress = [];

        // Lemo earned progress
        $totalEarned = (int) WalletTransaction::where('user_id', $child->id)
            ->where('amount', '>', 0)
            ->sum('amount');
        $progress[AchievementBadge::TYPE_LEMO_EARNED] = $this->calculateProgress(
            AchievementBadge::TYPE_LEMO_EARNED,
            $totalEarned,
            $child
        );

        // Goals completed progress
        $goalsCompleted = Goal::where('child_id', $child->id)
            ->where('status', Goal::STATUS_COMPLETED)
            ->count();
        $progress[AchievementBadge::TYPE_GOALS_COMPLETED] = $this->calculateProgress(
            AchievementBadge::TYPE_GOALS_COMPLETED,
            $goalsCompleted,
            $child
        );

        // Awards redeemed progress
        $awardsRedeemed = AwardRedemption::where('child_id', $child->id)->count();
        $progress[AchievementBadge::TYPE_AWARDS_REDEEMED] = $this->calculateProgress(
            AchievementBadge::TYPE_AWARDS_REDEEMED,
            $awardsRedeemed,
            $child
        );

        $bestDay = (int) DailyCompletion::query()
            ->where('user_id', $child->id)
            ->max('goals_completed');
        $progress[AchievementBadge::TYPE_UNSTOPPABLE] = $this->calculateProgress(
            AchievementBadge::TYPE_UNSTOPPABLE,
            min(DailyGoalMomentumService::GOALS_REQUIRED, $bestDay),
            $child,
        );

        $longestWeeklyStreak = (int) ($this->weeklyStreakService->getData($child)['longest_streak'] ?? 0);
        $progress[AchievementBadge::TYPE_WEEKLY_STREAK] = $this->calculateProgress(
            AchievementBadge::TYPE_WEEKLY_STREAK,
            $longestWeeklyStreak,
            $child,
        );

        return $progress;
    }

    /**
     * Send push notifications for achievement badge earned
     */
    protected function sendBadgeNotifications(User $child, string $badgeType, int $threshold): void
    {
        \Log::info('achievement.badge.sending_notifications', [
            'child_id' => $child->id,
            'badge_type' => $badgeType,
            'threshold' => $threshold,
        ]);

        try {
            // Check if kid has push notifications enabled
            if ($child->notificationEnabled('push_enabled')) {
                $this->pushService->sendAchievementBadgeToKid($child, $badgeType, $threshold);
                \Log::info('achievement.badge.notification.sent_to_kid', [
                    'child_id' => $child->id,
                    'badge_type' => $badgeType,
                ]);
            }

            // Notify all parents in the family
            if ($child->family_id) {
                $parents = User::where('family_id', $child->family_id)
                    ->where('role', 'parent')
                    ->get();

                \Log::info('achievement.badge.found_parents', [
                    'child_id' => $child->id,
                    'parent_count' => $parents->count(),
                ]);

                foreach ($parents as $parent) {
                    if ($parent->notificationEnabled('push_enabled')) {
                        $this->pushService->sendAchievementBadgeToParent($parent, $child, $badgeType, $threshold);
                        \Log::info('achievement.badge.notification.sent_to_parent', [
                            'parent_id' => $parent->id,
                            'child_id' => $child->id,
                            'badge_type' => $badgeType,
                            'threshold' => $threshold,
                        ]);
                    } else {
                        \Log::info('achievement.badge.notification.skipped_parent', [
                            'parent_id' => $parent->id,
                            'reason' => 'push_enabled is false',
                        ]);
                    }
                }
            }
        } catch (\Throwable $e) {
            \Log::error('achievement.badge.notification.failed', [
                'child_id' => $child->id,
                'badge_type' => $badgeType,
                'threshold' => $threshold,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    /**
     * Calculate progress towards next badge tier
     */
    protected function calculateProgress(string $badgeType, int $currentValue, User $child): array
    {
        $thresholds = self::THRESHOLDS[$badgeType] ?? [];
        $earnedTiers = AchievementBadge::where('user_id', $child->id)
            ->where('badge_type', $badgeType)
            ->pluck('badge_tier')
            ->toArray();

        $currentTier = count($earnedTiers);
        $nextThreshold = $thresholds[$currentTier] ?? null;
        $prevThreshold = $currentTier > 0 ? $thresholds[$currentTier - 1] : 0;

        return [
            'current' => $currentValue,
            'currentTier' => $currentTier,
            'maxTier' => count($thresholds),
            'nextThreshold' => $nextThreshold,
            'prevThreshold' => $prevThreshold,
            'progress' => $nextThreshold
                ? min(100, round(($currentValue - $prevThreshold) / ($nextThreshold - $prevThreshold) * 100))
                : 100,
            'completed' => $nextThreshold === null,
        ];
    }
}
