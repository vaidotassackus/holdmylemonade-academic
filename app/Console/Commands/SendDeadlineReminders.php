<?php

namespace App\Console\Commands;

use App\Models\Goal;
use App\Models\User;
use App\Services\FirebasePushService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendDeadlineReminders extends Command
{
    protected $signature = 'deadline-reminders:send {family_id?}';

    protected $description = 'Send push notifications for goals with deadlines today';

    public function handle(): int
    {
        $familyId = $this->argument('family_id');
        $pushService = app(FirebasePushService::class);

        $utcToday = Carbon::now('UTC')->toDateString();
        $goals = Goal::query()
            ->whereNotNull('deadline_at')
            ->whereBetween('deadline_at', [
                Carbon::parse($utcToday)->subDay()->toDateString(),
                Carbon::parse($utcToday)->addDay()->toDateString(),
            ])
            ->where('status', '!=', Goal::STATUS_COMPLETED)
            ->with(['child' => fn ($q) => $q->select('*'), 'child.family'])
            ->when($familyId, fn ($q) => $q->where('family_id', (int) $familyId))
            ->get();

        $sentToKids = 0;
        $sentToParents = 0;

        foreach ($goals as $goal) {
            $child = $goal->child;
            if (! $child || ! $child->family_id) {
                continue;
            }

            $localNow = Carbon::now($this->timezoneFor($child));
            if ($localNow->hour !== 17 || $localNow->minute >= 15) {
                continue;
            }

            $today = $localNow->toDateString();
            $deadlineDate = $goal->deadline_at ? $goal->deadline_at->toDateString() : null;
            if ($deadlineDate !== $today) {
                continue;
            }

            if ($this->alreadyRemindedToday($goal, $child, $today)) {
                continue;
            }

            $locale = $child->last_locale
                ?? $child->family?->default_locale
                ?? config('app.locale');
            app()->setLocale($locale);

            // Send to kid (push only: check push_enabled and push_goal_deadline_reminder)
            if ($child->notificationEnabled('push_enabled') && $child->notificationEnabled('push_goal_deadline_reminder')) {
                $pushService->sendGoalDeadlineReminderToKid($child, $goal);
                $sentToKids++;
            }

            // Send to all parents in the family
            $parents = User::where('family_id', $child->family_id)
                ->where('role', 'parent')
                ->get();

            foreach ($parents as $parent) {
                $parentLocale = $parent->last_locale
                    ?? $parent->family?->default_locale
                    ?? config('app.locale');
                app()->setLocale($parentLocale);

                // Push only: check push_enabled and push_goal_deadline_reminder
                if ($parent->notificationEnabled('push_enabled') && $parent->notificationEnabled('push_goal_deadline_reminder')) {
                    $pushService->sendGoalDeadlineReminderToParent($parent, $goal, $child);
                    $sentToParents++;
                }
            }

            $goal->forceFill(['deadline_reminder_sent_at' => now()])->save();
        }

        $this->info("✅ Deadline reminders sent: {$sentToKids} to kids, {$sentToParents} to parents");

        return self::SUCCESS;
    }

    private function timezoneFor(User $user): string
    {
        return $user->preferredTimezone();
    }

    private function alreadyRemindedToday(Goal $goal, User $child, string $today): bool
    {
        if (! $goal->deadline_reminder_sent_at) {
            return false;
        }

        $lastSent = Carbon::parse($goal->deadline_reminder_sent_at, $this->timezoneFor($child))
            ->toDateString();

        return $lastSent === $today;
    }
}
