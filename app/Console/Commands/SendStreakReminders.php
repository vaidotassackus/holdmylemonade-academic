<?php

namespace App\Console\Commands;

use App\Models\DailyCompletion;
use App\Models\Goal;
use App\Models\LiveActivityToken;
use App\Models\Streak;
use App\Models\User;
use App\Services\FirebasePushService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class SendStreakReminders extends Command
{
    protected $signature = 'app:send-streak-reminders';

    protected $description = 'Send push notifications to users with active streaks who haven\'t completed a goal today';

    /**
     * Four hours before midnight the countdown goes to the lock screen
     * (the native apps), the kid's own and the parents'.
     */
    private const LIVE_ACTIVITY_HOUR = 20;

    public function handle(): int
    {
        $pushService = app(FirebasePushService::class);
        $kidSent = 0;
        $parentSent = 0;
        $activitiesStarted = 0;

        $activitiesEnded = $this->endYesterdaysLiveActivities($pushService);

        // Get all users with active streaks (current_streak > 0)
        $streaks = Streak::where('current_streak', '>', 0)
            ->with('user')
            ->get();

        foreach ($streaks as $streak) {
            $user = $streak->user;

            if (! $user || $user->role !== 'kid') {
                continue;
            }

            $localNow = Carbon::now($this->timezoneFor($user));
            $today = $localNow->toDateString();

            $completedToday = DailyCompletion::where('user_id', $user->id)
                ->whereDate('completion_date', $today)
                ->exists();

            if ($completedToday) {
                continue;
            }

            $hasActiveGoals = Goal::where('child_id', $user->id)
                ->where('status', Goal::STATUS_ACTIVE)
                ->exists();

            if (! $hasActiveGoals) {
                continue;
            }

            if ($localNow->hour === self::LIVE_ACTIVITY_HOUR && $localNow->minute < 15) {
                $activitiesStarted += $this->startLiveActivity($pushService, $user, (int) $streak->current_streak, $localNow, $today);
            }

            if ($localNow->hour === 18 && $localNow->minute < 15) {
                if ($this->alreadyRemindedToday($user, $today)) {
                    continue;
                }

                if (! $user->notificationEnabled('push_enabled') || ! $user->notificationEnabled('push_streak_reminder')) {
                    continue;
                }

                $locale = $user->last_locale
                    ?? $user->family?->default_locale
                    ?? config('app.locale');
                app()->setLocale($locale);

                $pushService->sendStreakReminder($user, $streak->current_streak);
                $user->forceFill(['last_streak_reminder_at' => now()])->save();
                $kidSent++;

                continue;
            }

            if ($localNow->hour !== self::LIVE_ACTIVITY_HOUR || $localNow->minute >= 15) {
                continue;
            }

            $parents = User::where('family_id', $user->family_id)
                ->where('role', 'parent')
                ->get();

            foreach ($parents as $parent) {
                if (! $parent->notificationEnabled('push_enabled') || ! $parent->notificationEnabled('push_parent_streak_risk')) {
                    continue;
                }

                if ($this->alreadyRemindedParentToday($parent, $user, $today)) {
                    continue;
                }

                $locale = $parent->last_locale
                    ?? $parent->family?->default_locale
                    ?? config('app.locale');
                app()->setLocale($locale);

                // The kid's countdown goes to the parent's lock screen too.
                // Its own alert says what the reminder would, so a phone
                // that got it is not told twice.
                $started = $pushService->startStreakActivityForParent(
                    $parent,
                    $user,
                    (int) $streak->current_streak,
                    $localNow->copy()->addDay()->startOfDay(),
                );
                if ($started > 0) {
                    $activitiesStarted += $started;
                    $this->markParentRemindedToday($parent, $user, $today);

                    continue;
                }

                if ($streak->current_streak < 2) {
                    continue;
                }

                $pushService->sendStreakRiskToParent($parent, $user, $streak->current_streak);
                $this->markParentRemindedToday($parent, $user, $today);
                $parentSent++;
            }
        }

        $this->info("✅ Kid streak reminders sent: {$kidSent}");
        $this->info("✅ Parent streak risk reminders sent: {$parentSent}");
        $this->info("✅ Streak Live Activities started: {$activitiesStarted}, ended after midnight: {$activitiesEnded}");

        return self::SUCCESS;
    }

    /**
     * Once a day per kid, on the phones that can show it.
     */
    private function startLiveActivity(FirebasePushService $pushService, User $kid, int $currentStreak, Carbon $localNow, string $today): int
    {
        if (! $kid->notificationEnabled('push_enabled') || ! $kid->notificationEnabled('push_streak_reminder')) {
            return 0;
        }

        $cacheKey = "streak-live-activity:{$kid->id}:{$today}";
        if (Cache::has($cacheKey)) {
            return 0;
        }

        $midnight = $localNow->copy()->addDay()->startOfDay();
        Cache::put($cacheKey, true, $midnight);

        return $pushService->startStreakActivity($kid, $currentStreak, $midnight);
    }

    /**
     * A countdown nobody answered is still on the lock screen after
     * midnight, and the app may not be opened to take it down.
     */
    private function endYesterdaysLiveActivities(FirebasePushService $pushService): int
    {
        $ended = 0;

        $kids = LiveActivityToken::query()
            ->where('activity', LiveActivityToken::ACTIVITY_STREAK)
            ->with(['deviceToken.user', 'subject'])
            ->get()
            // On a parent's phone the day that counts is still the kid's.
            ->map(fn (LiveActivityToken $token) => [$token, $token->subject ?? $token->deviceToken?->user])
            ->filter(fn (array $pair) => $pair[1]
                && $pair[0]->created_at->lt(Carbon::now($this->timezoneFor($pair[1]))->startOfDay()))
            ->map(fn (array $pair) => $pair[1])
            ->unique('id');

        foreach ($kids as $kid) {
            $streak = (int) (Streak::where('user_id', $kid->id)->value('current_streak') ?? 0);
            $ended += $pushService->endStreakActivity($kid, $streak, false);
        }

        return $ended;
    }

    private function timezoneFor(User $user): string
    {
        return $user->preferredTimezone();
    }

    private function alreadyRemindedToday(User $user, string $today): bool
    {
        if (! $user->last_streak_reminder_at) {
            return false;
        }

        $lastSent = Carbon::parse($user->last_streak_reminder_at, $this->timezoneFor($user))
            ->toDateString();

        return $lastSent === $today;
    }

    private function alreadyRemindedParentToday(User $parent, User $child, string $today): bool
    {
        return Cache::has($this->parentReminderCacheKey($parent, $child, $today));
    }

    private function markParentRemindedToday(User $parent, User $child, string $today): void
    {
        Cache::put(
            $this->parentReminderCacheKey($parent, $child, $today),
            true,
            Carbon::now($this->timezoneFor($child))->endOfDay()
        );
    }

    private function parentReminderCacheKey(User $parent, User $child, string $today): string
    {
        return "streak-risk-parent-reminder:{$parent->id}:{$child->id}:{$today}";
    }
}
