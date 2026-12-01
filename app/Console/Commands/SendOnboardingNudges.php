<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\OnboardingNudgeNotification;
use App\Services\FirebasePushService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SendOnboardingNudges extends Command
{
    protected $signature = 'onboarding-nudges:send
        {--family= : Limit to one family id}
        {--dry-run : Report what would be sent without sending}';

    protected $description = 'Nudge families during their first 72 hours, aimed at the setup step they stopped on.';

    /**
     * Checkpoints in hours after the family registered. The growth report measures
     * a completed goal within 72 hours, and nothing else reaches a family that early:
     * reengagement-goals:send only starts at three days inactive.
     */
    private const CHECKPOINT_HOURS = [1 => 24, 2 => 48];

    /** After this the family is no longer onboarding, and reengagement takes over. */
    private const WINDOW_HOURS = 72;

    /** Nudges go out during waking hours only, at the first run after a checkpoint is due. */
    private const DAY_START_HOUR = 9;

    private const DAY_END_HOUR = 20;

    public function handle(FirebasePushService $push): int
    {
        $familyId = $this->option('family') ? (int) $this->option('family') : null;
        $dryRun = (bool) $this->option('dry-run');
        $sentPush = 0;
        $sentEmail = 0;
        $skippedNoChannel = 0;

        $parents = User::query()
            ->where('role', 'parent')
            ->whereNotNull('family_id')
            ->whereHas('family', fn ($query) => $query->where('created_at', '>=', now()->subHours(self::WINDOW_HOURS)))
            ->when($familyId, fn ($query) => $query->where('family_id', $familyId))
            ->with('family')
            ->withCount('deviceTokens')
            ->get();

        foreach ($parents as $parent) {
            $registeredAt = $parent->family?->created_at;

            if (! $registeredAt) {
                continue;
            }

            $dueStep = $this->dueStep(now()->diffInMinutes($registeredAt, true));

            if ($dueStep === 0 || (int) $parent->onboarding_nudge_step >= $dueStep) {
                continue;
            }

            $localNow = Carbon::now($parent->preferredTimezone());

            if (! $dryRun && ! $this->isWakingHour($localNow)) {
                continue;
            }

            $state = $this->stateFor((int) $parent->family_id);

            // Activated already: the whole point of the sequence is done.
            if ($state === null) {
                $parent->forceFill(['onboarding_nudge_step' => $dueStep])->save();

                continue;
            }

            $pushAllowed = $parent->notificationEnabled('push_enabled')
                && $parent->notificationEnabled('push_onboarding_nudge')
                && ((int) ($parent->device_tokens_count ?? 0) > 0);

            $emailAllowed = ! empty($parent->email)
                && $parent->notificationEnabled('onboarding_nudge');

            if (! $pushAllowed && ! $emailAllowed) {
                $skippedNoChannel++;

                continue;
            }

            if ($dryRun) {
                $this->line(sprintf(
                    'DRY RUN -> parent #%d (%s) step %d, state %s, via %s',
                    $parent->id,
                    $parent->email,
                    $dueStep,
                    $state,
                    $pushAllowed ? 'push' : 'email'
                ));
                $pushAllowed ? $sentPush++ : $sentEmail++;

                continue;
            }

            $path = $state === 'no_child' ? '/family' : '/family-goals';

            if ($pushAllowed) {
                $push->sendOnboardingNudge($parent, $state, $path);
                $sentPush++;
            } else {
                $parent->notify(new OnboardingNudgeNotification($state, $path));
                $sentEmail++;
            }

            $parent->forceFill(['onboarding_nudge_step' => $dueStep])->save();
        }

        $this->info(sprintf('%s push: %d, email: %d, no channel: %d',
            $dryRun ? 'Would send' : 'Sent', $sentPush, $sentEmail, $skippedNoChannel));

        return self::SUCCESS;
    }

    /**
     * Highest checkpoint the family is old enough for, or 0 if none is due yet.
     *
     * Derived from age rather than an exact time match, so a missed scheduler run
     * delays the nudge instead of dropping it.
     */
    private function dueStep(float $ageInMinutes): int
    {
        $due = 0;

        foreach (self::CHECKPOINT_HOURS as $step => $hours) {
            if ($ageInMinutes >= $hours * 60) {
                $due = $step;
            }
        }

        return $due;
    }

    /**
     * Where the family stopped, or null once it has completed a goal.
     *
     * Reads the same growth events the activation report counts, so the nudge and
     * the metric it is meant to move can never disagree.
     */
    private function stateFor(int $familyId): ?string
    {
        $events = DB::table('family_growth_events')
            ->where('family_id', $familyId)
            ->whereIn('event', ['child_created', 'goal_created', 'goal_completed'])
            ->pluck('event')
            ->unique();

        return match (true) {
            $events->contains('goal_completed') => null,
            $events->contains('goal_created') => 'no_completion',
            $events->contains('child_created') => 'no_goal',
            default => 'no_child',
        };
    }

    private function isWakingHour(Carbon $localNow): bool
    {
        return $localNow->hour >= self::DAY_START_HOUR && $localNow->hour <= self::DAY_END_HOUR;
    }
}
