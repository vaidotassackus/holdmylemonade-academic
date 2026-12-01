<?php

namespace App\Services;

use App\Models\DailyCompletion;
use App\Models\Streak;
use App\Models\StreakBadge;
use App\Models\StreakFreeze;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class StreakService
{
    protected FirebasePushService $pushService;

    public function __construct(
        FirebasePushService $pushService,
        private WeeklyStreakService $weeklyStreakService,
    ) {
        $this->pushService = $pushService;
    }

    /**
     * Badge milestones
     */
    protected const MILESTONES = [7, 14, 30, 50, 100, 365, 500, 1000];

    protected const FREEZE_MIN_STREAK = 5;

    protected const FREEZE_WEEKLY_LIMIT = 1;

    protected const FREEZE_WEEKLY_LIMIT_PREMIUM = 2;

    /**
     * Record a goal completion and update streak data
     */
    public function recordCompletion(User $child, ?Carbon $completionDate = null, bool $countGoal = true): array
    {
        if ($child->role !== 'kid') {
            return $this->getStreakData($child);
        }

        $completionDate = $this->localDateString($child, $completionDate);

        // Upsert daily completion record
        $daily = DailyCompletion::query()
            ->where('user_id', $child->id)
            ->whereDate('completion_date', $completionDate)
            ->first();

        if (! $daily) {
            $daily = DailyCompletion::query()->create([
                'user_id' => $child->id,
                'completion_date' => $completionDate,
                'goals_completed' => 0,
            ]);
        }

        if ($countGoal) {
            $daily->increment('goals_completed');
        }

        $daily->refresh();

        // Recalculate streak
        $history = $this->calculateStreaksFromHistory($child, true);
        $currentStreak = $history['current_streak'];

        // Get existing streak record or create new one
        $streak = Streak::firstOrNew(['user_id' => $child->id]);
        $streak->current_streak = $currentStreak;
        $streak->last_completion_date = $completionDate;

        $streak->longest_streak = $history['longest_streak'];

        $streak->save();

        // Today's goal is done: the countdown on the lock screen has
        // nothing left to count.
        if ($completionDate === $this->localDateString($child, null)) {
            $this->endStreakLiveActivity($child, $currentStreak);
        }

        // Check and award badges
        $newBadges = $this->checkAndAwardBadges($child, $currentStreak);

        $data = $this->getStreakData($child);
        $data['new_badges'] = $newBadges;
        $data['completion_date'] = $completionDate;
        $data['goals_completed_today'] = (int) $daily->goals_completed;

        return $data;
    }

    /**
     * Turns the streak Live Activity (native iOS app) to "safe" and lets it
     * leave. A push that fails must never undo a finished goal.
     */
    private function endStreakLiveActivity(User $child, int $currentStreak): void
    {
        try {
            $this->pushService->endStreakActivity(
                $child,
                $currentStreak,
                true,
                now()->addMinutes(15),
            );
        } catch (\Throwable $exception) {
            Log::warning('Could not end the streak Live Activity.', [
                'user_id' => $child->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Get cached streak data for a user
     */
    public function getStreakData(User $child): array
    {
        if ($child->role !== 'kid') {
            return [
                'current_streak' => 0,
                'longest_streak' => 0,
                'badges' => [],
                'completed_today' => false,
                'weekly_streak' => $this->weeklyStreakService->getData($child),
                'freeze_min_streak' => self::FREEZE_MIN_STREAK,
                'freeze_limit' => self::FREEZE_WEEKLY_LIMIT,
                'freeze_used_this_week' => 0,
                'freeze_remaining_this_week' => self::FREEZE_WEEKLY_LIMIT,
                // Deprecated aliases for older mobile clients.
                'freeze_used_this_month' => 0,
                'freeze_remaining_this_month' => self::FREEZE_WEEKLY_LIMIT,
                'freeze_unlocked' => false,
            ];
        }

        $history = $this->calculateStreaksFromHistory($child, true);
        $currentStreak = $history['current_streak'];
        $latestCompletionDate = DailyCompletion::where('user_id', $child->id)->max('completion_date');
        $streak = Streak::firstOrNew(['user_id' => $child->id]);

        if ($latestCompletionDate || $streak->exists) {
            $streak->current_streak = $currentStreak;
            $streak->last_completion_date = $latestCompletionDate;
            $streak->longest_streak = $history['longest_streak'];
            $streak->save();
        }

        $badges = $this->getBadgesForUser($child);

        // Check if completed today
        $today = $this->localDateString($child);
        $completedToday = DailyCompletion::where('user_id', $child->id)
            ->where('completion_date', $today)
            ->exists();

        $this->debugLog('[StreakService::getStreakData] completed_today check', [
            'user_id' => $child->id,
            'today_date' => $today,
            'user_timezone' => $this->timezoneFor($child),
            'completed_today' => $completedToday,
            'last_completion_date' => $streak->last_completion_date ?? null,
        ]);

        $freezeData = $this->getFreezeData($child, $currentStreak);

        return array_merge([
            'current_streak' => (int) ($streak->current_streak ?? $currentStreak),
            'longest_streak' => (int) ($streak->longest_streak ?? $currentStreak),
            'badges' => $badges->toArray(),
            'completed_today' => $completedToday,
            'weekly_streak' => $this->weeklyStreakService->getData($child),
        ], $freezeData);
    }

    /**
     * Calculate current streak from daily_completions history
     */
    public function calculateStreakFromHistory(User $child, bool $consumeFreezes = false): int
    {
        return $this->calculateStreaksFromHistory($child, $consumeFreezes)['current_streak'];
    }

    /**
     * Calculate current and longest streaks using the same weekly freeze rules.
     *
     * @return array{current_streak: int, longest_streak: int}
     */
    public function calculateStreaksFromHistory(User $child, bool $consumeFreezes = false): array
    {
        $tz = $this->timezoneFor($child);

        $completions = DailyCompletion::where('user_id', $child->id)
            ->orderBy('completion_date', 'asc')
            ->pluck('completion_date')
            ->map(fn ($d) => Carbon::parse($d, $tz)->toDateString())
            ->unique()
            ->values();

        if ($completions->isEmpty()) {
            return [
                'current_streak' => 0,
                'longest_streak' => 0,
            ];
        }

        $freezeDates = $this->loadFreezeUsage($child);
        $freezeLimit = $this->weeklyFreezeLimit($child);

        $streak = 1;
        $longestStreak = 1;
        $previousCompletion = Carbon::parse($completions->first(), $tz)->startOfDay();

        foreach ($completions->skip(1) as $completionDate) {
            $currentCompletion = Carbon::parse($completionDate, $tz)->startOfDay();
            $gapDays = $previousCompletion->diffInDays($currentCompletion) - 1;
            $isCovered = true;

            if ($gapDays > 0) {
                $missingDate = $previousCompletion->copy()->addDay();

                for ($i = 0; $i < $gapDays; $i++) {
                    if (! $this->coverMissingDayWithFreeze(
                        $child,
                        $missingDate,
                        $streak,
                        $freezeLimit,
                        $freezeDates,
                        $consumeFreezes
                    )) {
                        $isCovered = false;
                        break;
                    }

                    $missingDate->addDay();
                }
            }

            if ($isCovered) {
                $streak++;
            } else {
                $streak = 1;
            }

            $longestStreak = max($longestStreak, $streak);
            $previousCompletion = $currentCompletion;
        }

        // Streak remains active if there is completion today or yesterday,
        // or if every missed day up to yesterday is covered by freeze(s).
        $today = Carbon::now($tz)->startOfDay();
        $yesterday = $today->copy()->subDay();
        $latestCompletion = Carbon::parse($completions->last(), $tz)->startOfDay();

        if ($latestCompletion->lt($yesterday)) {
            $missingDate = $latestCompletion->copy()->addDay();

            while ($missingDate->lte($yesterday)) {
                if (! $this->coverMissingDayWithFreeze(
                    $child,
                    $missingDate,
                    $streak,
                    $freezeLimit,
                    $freezeDates,
                    $consumeFreezes
                )) {
                    $streak = 0;
                    break;
                }

                $missingDate->addDay();
            }
        }

        return [
            'current_streak' => $streak,
            'longest_streak' => $longestStreak,
        ];
    }

    private function getFreezeData(User $child, int $currentStreak): array
    {
        $tz = $this->timezoneFor($child);
        $now = Carbon::now($tz);
        $weekStart = $now->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
        $limit = $this->weeklyFreezeLimit($child);
        $usedInWindow = StreakFreeze::where('user_id', $child->id)
            ->whereBetween('freeze_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->count();

        return [
            'freeze_min_streak' => self::FREEZE_MIN_STREAK,
            'freeze_limit' => $limit,
            'freeze_used_this_week' => (int) $usedInWindow,
            'freeze_remaining_this_week' => max(0, $limit - $usedInWindow),
            'freeze_week_starts_on' => $weekStart->toDateString(),
            'freeze_resets_at' => $weekStart->copy()->addWeek()->toIso8601String(),
            // Deprecated aliases for older mobile clients. Values now represent the current week.
            'freeze_used_this_month' => (int) $usedInWindow,
            'freeze_remaining_this_month' => max(0, $limit - $usedInWindow),
            'freeze_unlocked' => $currentStreak >= self::FREEZE_MIN_STREAK,
        ];
    }

    private function weeklyFreezeLimit(User $child): int
    {
        $isPremium = (bool) $child->is_premium;

        if (! $isPremium && $child->family_id) {
            $family = $child->relationLoaded('family')
                ? $child->family
                : $child->family()->select(['id', 'is_premium'])->first();
            $isPremium = (bool) ($family?->is_premium ?? false);
        }

        return $isPremium ? self::FREEZE_WEEKLY_LIMIT_PREMIUM : self::FREEZE_WEEKLY_LIMIT;
    }

    private function loadFreezeUsage(User $child): array
    {
        $freezeDates = [];

        $records = StreakFreeze::where('user_id', $child->id)
            ->pluck('freeze_date');

        foreach ($records as $record) {
            $date = Carbon::parse($record)->toDateString();
            $freezeDates[$date] = true;
        }

        return $freezeDates;
    }

    private function coverMissingDayWithFreeze(
        User $child,
        Carbon $missingDate,
        int $currentStreak,
        int $weeklyLimit,
        array &$freezeDates,
        bool $consumeFreezes
    ): bool {
        $date = $missingDate->toDateString();

        if (isset($freezeDates[$date])) {
            return true;
        }

        if ($currentStreak < self::FREEZE_MIN_STREAK) {
            return false;
        }

        $used = $this->countFreezeUsageForWeek($missingDate, $freezeDates);

        if ($used >= $weeklyLimit) {
            return false;
        }

        if ($consumeFreezes) {
            StreakFreeze::firstOrCreate([
                'user_id' => $child->id,
                'freeze_date' => $date,
            ]);
        }

        $freezeDates[$date] = true;

        return true;
    }

    private function countFreezeUsageForWeek(Carbon $anchorDate, array $freezeDates): int
    {
        $windowStart = $anchorDate->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $windowEnd = $anchorDate->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();
        $count = 0;

        foreach ($freezeDates as $date => $used) {
            if (! $used) {
                continue;
            }

            if ($date >= $windowStart && $date <= $windowEnd) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Calculate longest streak from history (for backfill purposes)
     */
    public function calculateLongestStreakFromHistory(User $child): int
    {
        return $this->calculateStreaksFromHistory($child)['longest_streak'];
    }

    private function timezoneFor(User $child): string
    {
        $current = $child->preferredTimezone();
        $headerTz = null;

        try {
            $headerTz = request()?->header('X-User-Timezone');
        } catch (\Throwable $e) {
            $headerTz = null;
        }

        if ($headerTz && $this->isValidTimezone($headerTz)) {
            if (empty($child->timezone) || $current === 'UTC') {
                $child->forceFill(['timezone' => $headerTz])->save();

                return $headerTz;
            }
        }

        return $current;
    }

    private function isValidTimezone(string $timezone): bool
    {
        return in_array($timezone, \DateTimeZone::listIdentifiers(), true);
    }

    private function localDateString(User $child, ?Carbon $date = null): string
    {
        $tz = $this->timezoneFor($child);
        $dt = $date ? $date->copy()->setTimezone($tz) : Carbon::now($tz);

        return $dt->toDateString();
    }

    /**
     * Check if user reached any milestones and award badges
     * Returns array of newly earned badges
     */
    public function checkAndAwardBadges(User $child, int $currentStreak, bool $sendNotifications = true): array
    {
        $newBadges = [];

        if ($child->role !== 'kid' || $currentStreak === 0) {
            return $newBadges;
        }

        foreach (self::MILESTONES as $milestone) {
            if ($currentStreak >= $milestone) {
                $badgeType = 'streak_'.$milestone;

                // Check if badge already awarded
                $existingBadge = StreakBadge::where('user_id', $child->id)
                    ->where('badge_type', $badgeType)
                    ->first();

                if (! $existingBadge) {
                    $badge = StreakBadge::create([
                        'user_id' => $child->id,
                        'badge_type' => $badgeType,
                        'badge_value' => $milestone,
                        'earned_at' => now(),
                    ]);
                    $newBadges[] = $badge;

                    // Send push notification to kid
                    if ($sendNotifications) {
                        $this->sendBadgeNotifications($child, $milestone);
                    }
                }
            }
        }

        return $newBadges;
    }

    /**
     * Get all badges earned by user
     */
    public function getBadgesForUser(User $child): Collection
    {
        if ($child->role !== 'kid') {
            return collect();
        }

        return StreakBadge::where('user_id', $child->id)
            ->orderBy('earned_at', 'desc')
            ->get();
    }

    /**
     * Legacy method for backwards compatibility with goal_occurrences
     * (kept for reference, not used in new system)
     */
    public function currentStreak(User $child): int
    {
        return $this->getStreakData($child)['current_streak'];
    }

    /**
     * Send push notifications for badge earned
     */
    protected function sendBadgeNotifications(User $child, int $streakDays): void
    {
        $this->debugLog('streak.badge.sending_notifications', [
            'child_id' => $child->id,
            'streak_days' => $streakDays,
        ]);

        try {
            // Check if kid has push notifications enabled
            if ($child->notificationEnabled('push_enabled')) {
                $this->pushService->sendBadgeEarnedToKid($child, $streakDays);
                $this->debugLog('streak.badge.notification.sent_to_kid', [
                    'child_id' => $child->id,
                    'streak_days' => $streakDays,
                ]);
            }

            // Notify all parents in the family
            if ($child->family_id) {
                $parents = User::where('family_id', $child->family_id)
                    ->where('role', 'parent')
                    ->get();

                $this->debugLog('streak.badge.found_parents', [
                    'child_id' => $child->id,
                    'parent_count' => $parents->count(),
                ]);

                foreach ($parents as $parent) {
                    if ($parent->notificationEnabled('push_enabled')) {
                        $this->pushService->sendBadgeEarnedToParent($parent, $child, $streakDays);
                        $this->debugLog('streak.badge.notification.sent_to_parent', [
                            'parent_id' => $parent->id,
                            'child_id' => $child->id,
                            'streak_days' => $streakDays,
                        ]);
                    } else {
                        $this->debugLog('streak.badge.notification.skipped_parent', [
                            'parent_id' => $parent->id,
                            'reason' => 'push_enabled is false',
                        ]);
                    }
                }
            }
        } catch (\Throwable $e) {
            \Log::error('streak.badge.notification.failed', [
                'child_id' => $child->id,
                'streak_days' => $streakDays,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }

    private function debugLog(string $message, array $context = []): void
    {
        if (app()->environment(['local', 'testing'])) {
            Log::info($message, $context);
        }
    }
}
