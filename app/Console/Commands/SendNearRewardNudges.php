<?php

namespace App\Console\Commands;

use App\Models\Family;
use App\Models\ProductMomentImpression;
use App\Models\User;
use App\Notifications\NearRewardNotification;
use App\Services\DashboardProductMomentService;
use App\Services\FirebasePushService;
use App\Services\RewardProgressService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendNearRewardNudges extends Command
{
    protected $signature = 'near-reward:send
        {--family= : Limit to one family id}
        {--dry-run : Report what would be sent without sending}';

    protected $description = 'Tell a family when a child is within reach of the reward they are saving for.';

    /** Afternoon and evening, when the family is likely together. */
    private const SEND_FROM_HOUR = 16;

    private const SEND_TO_HOUR = 20;

    /** Separate ledger entries, so "almost there" does not silence "you can redeem". */
    private const MOMENT_NEAR = 'near_reward';

    private const MOMENT_READY = 'reward_ready';

    public function handle(FirebasePushService $push, RewardProgressService $progressService): int
    {
        $familyId = $this->option('family') ? (int) $this->option('family') : null;
        $dryRun = (bool) $this->option('dry-run');
        $sent = 0;

        $families = Family::query()
            ->when($familyId, fn ($query) => $query->whereKey($familyId))
            ->pluck('id');

        foreach ($families as $id) {
            $parents = User::query()
                ->where('family_id', $id)
                ->where('role', 'parent')
                ->withCount('deviceTokens')
                ->get();

            $anchor = $parents->first();

            if (! $anchor) {
                continue;
            }

            if (! $dryRun && ! $this->isSendWindow(Carbon::now($anchor->preferredTimezone()))) {
                continue;
            }

            $progresses = $progressService->forUser($anchor);

            // Being able to redeem right now beats being close to it: a child who
            // has already saved enough is waiting on nobody, and until this was
            // added nothing told them so.
            $candidate = $this->affordableCandidate($progresses) ?? $this->closestCandidate($progresses);

            if (! $candidate) {
                continue;
            }

            $momentType = $candidate['can_redeem'] ? self::MOMENT_READY : self::MOMENT_NEAR;
            $subjectKey = "kid:{$candidate['child_id']}:award:{$candidate['award_id']}";
            $kid = User::query()
                ->whereKey($candidate['child_id'])
                ->withCount('deviceTokens')
                ->first();

            // The child owns the reward, so push to them when their app can receive
            // it. We deliberately do not e-mail a child about this: e-mailing a minor
            // is a heavier step than a push they opted into, and a parent is the one
            // who can create the goal that closes the gap anyway.
            $recipients = $kid && $this->canPush($kid)
                ? collect([$kid])
                : $parents->filter(fn (User $parent) => $this->canReach($parent));

            foreach ($recipients as $recipient) {
                $audienceKey = ProductMomentImpression::audienceKey($recipient);

                if ($this->alreadyShown((int) $id, $audienceKey, $subjectKey, $momentType)) {
                    continue;
                }

                if ($dryRun) {
                    $this->line(sprintf(
                        'DRY RUN -> %s #%d via %s: %s needs %d Lemo for "%s"',
                        $recipient->role, $recipient->id, $this->canPush($recipient) ? 'push' : 'email',
                        $candidate['child_name'], $candidate['remaining_lemo'], $candidate['award_title']
                    ));
                    $sent++;

                    continue;
                }

                if ($this->canPush($recipient)) {
                    $push->sendNearReward($recipient, $candidate);
                } else {
                    $recipient->notify(new NearRewardNotification($candidate));
                }

                $this->markShown((int) $id, $audienceKey, $subjectKey, $momentType);
                $sent++;
            }
        }

        $this->info(sprintf('%s %d near reward nudge(s).', $dryRun ? 'Would send' : 'Sent', $sent));

        return self::SUCCESS;
    }

    /**
     * A child who can already afford something, cheapest reward first.
     *
     * @param  array<int, array<string, mixed>>  $progresses
     * @return array<string, mixed>|null
     */
    private function affordableCandidate(array $progresses): ?array
    {
        return collect($progresses)
            ->filter(fn (array $p) => ! empty($p['can_redeem']) && ! empty($p['award_id']))
            ->sortBy('price_lemo')
            ->first();
    }

    /**
     * The child closest to their reward, using the same threshold as the dashboard
     * moment so the two never disagree about what counts as near.
     *
     * @param  array<int, array<string, mixed>>  $progresses
     * @return array<string, mixed>|null
     */
    private function closestCandidate(array $progresses): ?array
    {
        return collect($progresses)
            ->filter(fn (array $p) => (int) ($p['progress'] ?? 0) >= DashboardProductMomentService::NEAR_REWARD_MIN_PROGRESS
                && (int) ($p['remaining_lemo'] ?? 0) > 0
                && ! empty($p['award_id']))
            ->sortBy([['remaining_lemo', 'asc'], ['progress', 'desc']])
            ->first();
    }

    private function canPush(User $user): bool
    {
        return $user->notificationEnabled('push_enabled')
            && $user->notificationEnabled('push_near_reward')
            && ((int) ($user->device_tokens_count ?? 0) > 0);
    }

    /**
     * Push where we can, e-mail otherwise. Most families have no device token yet,
     * so a push-only nudge would quietly reach almost nobody. Parents only.
     */
    private function canReach(User $user): bool
    {
        return $this->canPush($user)
            || (! empty($user->email) && $user->notificationEnabled('near_reward'));
    }

    /**
     * Shares the impression ledger with the dashboard moment, so a family is never
     * told the same thing twice through two channels.
     */
    private function alreadyShown(int $familyId, string $audienceKey, string $subjectKey, string $momentType): bool
    {
        return ProductMomentImpression::query()
            ->where('fingerprint', ProductMomentImpression::fingerprint($familyId, $audienceKey, $momentType, $subjectKey))
            ->exists();
    }

    private function markShown(int $familyId, string $audienceKey, string $subjectKey, string $momentType): void
    {
        ProductMomentImpression::query()->create([
            'family_id' => $familyId,
            'audience_key' => $audienceKey,
            'moment_type' => $momentType,
            'subject_key' => $subjectKey,
            'fingerprint' => ProductMomentImpression::fingerprint($familyId, $audienceKey, $momentType, $subjectKey),
            'shown_at' => now(),
        ]);
    }

    private function isSendWindow(Carbon $localNow): bool
    {
        return $localNow->hour >= self::SEND_FROM_HOUR && $localNow->hour <= self::SEND_TO_HOUR;
    }
}
