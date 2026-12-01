<?php

namespace App\Console\Commands;

use App\Models\AwardRedemption;
use App\Models\Goal;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\PendingApprovalsNotification;
use App\Services\FirebasePushService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendPendingApprovalReminders extends Command
{
    protected $signature = 'approval-reminders:send
        {--family= : Limit to one family id}
        {--dry-run : Report what would be sent without sending}';

    protected $description = 'Remind parents about goals, submissions and reward redemptions still waiting for their decision.';

    /**
     * A child cannot move until a parent decides, so the item has to sit unhandled
     * for a while before we nudge. The event notification already fired instantly
     * when it was created.
     */
    private const STALE_AFTER_HOURS = 6;

    /**
     * Past this age the request is not a stalled decision any more, it is an
     * abandoned account. Nudging about something proposed months ago would turn
     * this into a win-back message, which reengagement-goals:send already owns.
     */
    private const STALE_UNTIL_DAYS = 14;

    /** Local hour of the evening send. Runs every 15 minutes, so one send per day. */
    private const SEND_HOUR = 19;

    public function handle(FirebasePushService $push): int
    {
        $familyId = $this->option('family') ? (int) $this->option('family') : null;
        $dryRun = (bool) $this->option('dry-run');
        $staleBefore = now()->subHours(self::STALE_AFTER_HOURS);
        $staleAfter = now()->subDays(self::STALE_UNTIL_DAYS);
        $sent = 0;

        $parents = User::query()
            ->where('role', 'parent')
            ->whereNotNull('family_id')
            ->when($familyId, fn ($query) => $query->where('family_id', $familyId))
            ->withCount('deviceTokens')
            ->get();

        foreach ($parents as $parent) {
            $localNow = Carbon::now($parent->preferredTimezone());

            if (! $dryRun && ! $this->isSendWindow($localNow)) {
                continue;
            }

            if ($this->alreadyRemindedToday($parent, $localNow)) {
                continue;
            }

            $pushAllowed = $parent->notificationEnabled('push_enabled')
                && $parent->notificationEnabled('push_pending_approvals')
                && ((int) ($parent->device_tokens_count ?? 0) > 0);

            $emailAllowed = ! empty($parent->email)
                && $parent->notificationEnabled('pending_approvals');

            if (! $pushAllowed && ! $emailAllowed) {
                continue;
            }

            $pending = $this->pendingFor((int) $parent->family_id, $staleBefore, $staleAfter);

            if ($pending['count'] === 0) {
                continue;
            }

            if ($dryRun) {
                $this->line(sprintf(
                    'DRY RUN -> parent #%d (%s): %d waiting (%s) via %s',
                    $parent->id,
                    $parent->email,
                    $pending['count'],
                    $pending['sample'] ?? 'no title',
                    $pushAllowed ? 'push' : 'email'
                ));
                $sent++;

                continue;
            }

            app()->setLocale(
                $parent->last_locale
                    ?? $parent->family?->default_locale
                    ?? config('app.locale')
            );

            if ($pushAllowed) {
                $push->sendPendingApprovalsReminder($parent, $pending['count'], $pending['sample']);
            } else {
                $parent->notify(new PendingApprovalsNotification($pending['count'], $pending['sample']));
            }

            $parent->forceFill(['last_approval_reminder_at' => now()])->save();
            $sent++;
        }

        $this->info(sprintf('%s %d parent reminder(s).', $dryRun ? 'Would send' : 'Sent', $sent));

        return self::SUCCESS;
    }

    /**
     * Everything in the family that is blocked on a parent decision and still recent
     * enough to be worth a nudge.
     *
     * @return array{count: int, sample: ?string}
     */
    private function pendingFor(int $familyId, Carbon $staleBefore, Carbon $staleAfter): array
    {
        $goals = Goal::query()
            ->where('family_id', $familyId)
            ->where('status', Goal::STATUS_PENDING)
            ->whereBetween('created_at', [$staleAfter, $staleBefore])
            ->orderBy('created_at')
            ->get(['id', 'title']);

        $redemptions = AwardRedemption::query()
            ->where('family_id', $familyId)
            ->where('status', 'pending')
            ->whereBetween('created_at', [$staleAfter, $staleBefore])
            ->orderBy('created_at')
            ->get(['id', 'award_title']);

        $submissions = Submission::query()
            ->where('status', 'submitted')
            ->whereBetween('submitted_at', [$staleAfter, $staleBefore])
            ->whereHas('child', fn ($query) => $query->where('family_id', $familyId))
            ->orderBy('submitted_at')
            ->get(['id', 'goal_occurrence_id']);

        $count = $goals->count() + $redemptions->count() + $submissions->count();

        $sample = $goals->first()->title
            ?? $redemptions->first()->award_title
            ?? null;

        return ['count' => $count, 'sample' => $sample];
    }

    private function isSendWindow(Carbon $localNow): bool
    {
        return $localNow->hour === self::SEND_HOUR && $localNow->minute < 15;
    }

    private function alreadyRemindedToday(User $parent, Carbon $localNow): bool
    {
        if (! $parent->last_approval_reminder_at) {
            return false;
        }

        return Carbon::parse($parent->last_approval_reminder_at, $localNow->timezone)->toDateString()
            === $localNow->toDateString();
    }
}
