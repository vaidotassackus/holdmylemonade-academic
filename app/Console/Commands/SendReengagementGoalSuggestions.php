<?php

namespace App\Console\Commands;

use App\Models\AwardRedemption;
use App\Models\Goal;
use App\Models\User;
use App\Notifications\ReengagementGoalSuggestionNotification;
use App\Services\FirebasePushService;
use App\Services\NextBestActionService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SendReengagementGoalSuggestions extends Command
{
    protected $signature = 'reengagement-goals:send
                            {family_id? : Optional family ID for targeted sending}
                            {--user_id= : Optional specific user ID}
                            {--force : Send immediately without local-time restriction}
                            {--dry-run : Print recipients but do not send}
                            {--any-inactivity : Include users with any inactivity >= 1 day}';

    protected $description = 'Send one personalized re-engagement push/email with ready goal for users inactive for 3-5 days.';

    private const SUGGESTIONS = [
        [
            'lemo' => 2,
            'titles' => [
                'lt' => '15 minučių skaitymo',
                'en' => '15 minutes of reading',
                'de' => '15 Minuten lesen',
            ],
        ],
        [
            'lemo' => 2,
            'titles' => [
                'lt' => '20 minučių lauke',
                'en' => '20 minutes outdoors',
                'de' => '20 Minuten draussen',
            ],
        ],
        [
            'lemo' => 2,
            'titles' => [
                'lt' => 'Padėti virtuvėje',
                'en' => 'Help in the kitchen',
                'de' => 'In der Kuche helfen',
            ],
        ],
        [
            'lemo' => 3,
            'titles' => [
                'lt' => 'Sukurti LEGO modelį',
                'en' => 'Build a LEGO model',
                'de' => 'Ein LEGO-Modell bauen',
            ],
        ],
        [
            'lemo' => 2,
            'titles' => [
                'lt' => '10 minučių kambario tvarkymo',
                'en' => '10 minutes of room cleanup',
                'de' => '10 Minuten Zimmer aufraumen',
            ],
        ],
        [
            'lemo' => 1,
            'titles' => [
                'lt' => 'Susiruošti kuprinę rytojui',
                'en' => 'Pack your school bag for tomorrow',
                'de' => 'Schultasche fur morgen packen',
            ],
        ],
    ];

    public function handle(): int
    {
        $familyId = $this->argument('family_id') ? (int) $this->argument('family_id') : null;
        $userId = $this->option('user_id') ? (int) $this->option('user_id') : null;
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');
        $anyInactivity = (bool) $this->option('any-inactivity');

        $users = User::query()
            ->whereNotNull('family_id')
            ->whereIn('role', ['parent', 'kid'])
            ->when($familyId, fn ($query) => $query->where('family_id', $familyId))
            ->when($userId, fn ($query) => $query->where('id', $userId))
            ->with('family:id,default_locale')
            ->withCount('deviceTokens')
            ->get();

        if ($users->isEmpty()) {
            $this->info('No users found for selected filters.');

            return self::SUCCESS;
        }

        [$kidActivityMap, $familyActivityMap] = $this->buildActivityMaps($users);

        $kidsByFamily = $users
            ->where('role', 'kid')
            ->groupBy('family_id')
            ->map(fn (Collection $collection) => $collection->values());

        $pushService = app(FirebasePushService::class);
        $nextBestActionService = app(NextBestActionService::class);

        $checked = 0;
        $eligible = 0;
        $sentPush = 0;
        $sentEmail = 0;
        $skippedByTime = 0;
        $skippedByInactivity = 0;
        $skippedNoChannel = 0;
        $skippedNoKid = 0;
        $skippedDuplicate = 0;
        $skippedPendingWork = 0;
        $failed = 0;

        foreach ($users as $user) {
            $checked++;

            $localNow = CarbonImmutable::now($this->timezoneFor($user));
            if (! $force && ! $this->isDailyWindow($localNow)) {
                $skippedByTime++;

                continue;
            }

            $lastActivityAt = $this->resolveLastActivityAt($user, $kidActivityMap, $familyActivityMap);
            if (! $lastActivityAt) {
                $skippedByInactivity++;

                continue;
            }

            $lastActivityLocalDate = $lastActivityAt->setTimezone($this->timezoneFor($user))->startOfDay();
            $inactiveDays = max(0, $lastActivityLocalDate->diffInDays($localNow->startOfDay(), false));
            $inactivityMatches = $anyInactivity
                ? $inactiveDays >= 1
                : ($inactiveDays >= 3 && $inactiveDays <= 5);

            if (! $inactivityMatches) {
                $skippedByInactivity++;

                continue;
            }

            $activityDate = $lastActivityLocalDate->toDateString();
            if ($this->alreadySentForActivity($user, $activityDate)) {
                $skippedDuplicate++;

                continue;
            }

            $pushAllowed = $user->notificationEnabled('push_enabled')
                && $user->notificationEnabled('push_reengagement_goal_suggestion')
                && ((int) ($user->device_tokens_count ?? 0) > 0);

            $emailAllowed = ! empty($user->email)
                && $user->notificationEnabled('reengagement_goal_suggestion');

            if (! $pushAllowed && ! $emailAllowed) {
                $skippedNoChannel++;

                continue;
            }

            $targetKid = $user->role === 'parent'
                ? $this->resolveTargetKid($user, $kidsByFamily, $kidActivityMap)
                : null;
            if ($user->role === 'parent' && ! $targetKid) {
                $skippedNoKid++;

                continue;
            }

            $blockingAction = $nextBestActionService->forUser($user, [
                'include_pending_actions' => true,
                'pending_source' => 'reengagement_guard',
                'goal_source' => 'reengagement_guard',
                'reward_source' => 'reengagement_guard',
                'kid_reward_source' => 'reengagement_guard',
            ]);

            if (is_array($blockingAction) && str_starts_with((string) ($blockingAction['type'] ?? ''), 'review_pending_')) {
                $skippedPendingWork++;

                continue;
            }

            $locale = $this->preferredLocale($user);
            $suggestion = $this->resolveSuggestion($user, $localNow);
            $goalTitle = (string) ($suggestion['titles'][$locale] ?? $suggestion['titles']['en']);
            $lemo = (int) ($suggestion['lemo'] ?? 1);
            $targetKidId = $targetKid?->id;
            $targetKidName = $targetKid?->name;

            $url = $this->buildPrefillUrl(
                title: $goalTitle,
                lemo: $lemo,
                inactiveDays: $inactiveDays,
                childId: $user->role === 'parent' ? $targetKidId : null
            );

            $childLabel = $targetKidName ?: $this->transForLocale($locale, 'mail.reengagement_goal.child_generic');
            $pushTitle = $this->transForLocale(
                $locale,
                $user->role === 'parent'
                    ? 'mail.reengagement_goal.push_title_parent'
                    : 'mail.reengagement_goal.push_title_kid'
            );
            $pushBody = $this->transForLocale(
                $locale,
                $user->role === 'parent'
                    ? 'mail.reengagement_goal.push_body_parent'
                    : 'mail.reengagement_goal.push_body_kid',
                [
                    'days' => $inactiveDays,
                    'goal' => $goalTitle,
                    'lemo' => $lemo,
                    'child' => $childLabel,
                ]
            );

            $data = [
                'type' => 'reengagement_goal_suggestion',
                'screen' => $user->role === 'parent' ? 'family_goals' : 'goals',
                'tab' => 'active',
                'inactive_days' => (string) $inactiveDays,
                'lemo' => (string) $lemo,
                'url' => $url,
            ];
            if ($targetKidId) {
                $data['child_id'] = (string) $targetKidId;
            }

            $eligible++;

            if ($dryRun) {
                $channel = $pushAllowed ? 'push' : 'email';
                $this->line(sprintf(
                    'DRY RUN -> user #%d (%s, %s, inactive %dd) via %s: %s',
                    $user->id,
                    $user->role,
                    $locale,
                    $inactiveDays,
                    $channel,
                    $url
                ));

                continue;
            }

            try {
                if ($pushAllowed) {
                    $pushService->sendReengagementGoalSuggestion($user, $pushTitle, $pushBody, $data);
                    $sentPush++;
                } else {
                    $user->notify(new ReengagementGoalSuggestionNotification(
                        inactiveDays: $inactiveDays,
                        goalTitle: $goalTitle,
                        lemo: $lemo,
                        path: $url,
                        childName: $targetKidName
                    ));
                    $sentEmail++;
                }

                $user->forceFill([
                    'last_reengagement_sent_at' => now(),
                    'last_reengagement_activity_date' => $activityDate,
                ])->save();
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('Re-engagement suggestion send failed.', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Checked users: {$checked}");
        $this->info("Eligible users: {$eligible}");
        $this->info("Sent push: {$sentPush}");
        $this->info("Sent email: {$sentEmail}");
        $this->info("Skipped by local-time window: {$skippedByTime}");
        $this->info("Skipped by inactivity filter: {$skippedByInactivity}");
        $this->info("Skipped (no channel): {$skippedNoChannel}");
        $this->info("Skipped (parent has no kids): {$skippedNoKid}");
        $this->info("Skipped (already sent for inactivity window): {$skippedDuplicate}");
        $this->info("Skipped (pending family work): {$skippedPendingWork}");
        $this->info("Failed: {$failed}");

        return self::SUCCESS;
    }

    private function buildActivityMaps(Collection $users): array
    {
        $kidIds = $users
            ->where('role', 'kid')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();

        $familyIds = $users
            ->pluck('family_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $kidActivityMap = [];
        $familyActivityMap = [];

        if (! empty($kidIds)) {
            $goalByKid = Goal::query()
                ->selectRaw('child_id, MAX(created_at) as created_max, MAX(completed_at) as completed_max, MAX(approved_at) as approved_max')
                ->whereIn('child_id', $kidIds)
                ->groupBy('child_id')
                ->get();

            foreach ($goalByKid as $row) {
                $this->mergeMaxTimestamp(
                    $kidActivityMap,
                    (int) $row->child_id,
                    $row->created_max,
                    $row->completed_max,
                    $row->approved_max
                );
            }

            $awardByKid = AwardRedemption::query()
                ->selectRaw('child_id, MAX(created_at) as created_max')
                ->whereIn('child_id', $kidIds)
                ->groupBy('child_id')
                ->get();

            foreach ($awardByKid as $row) {
                $this->mergeMaxTimestamp($kidActivityMap, (int) $row->child_id, $row->created_max);
            }
        }

        if (! empty($familyIds)) {
            $goalByFamily = Goal::query()
                ->selectRaw('family_id, MAX(created_at) as created_max, MAX(completed_at) as completed_max, MAX(approved_at) as approved_max')
                ->whereIn('family_id', $familyIds)
                ->groupBy('family_id')
                ->get();

            foreach ($goalByFamily as $row) {
                $this->mergeMaxTimestamp(
                    $familyActivityMap,
                    (int) $row->family_id,
                    $row->created_max,
                    $row->completed_max,
                    $row->approved_max
                );
            }

            $awardByFamily = AwardRedemption::query()
                ->selectRaw('family_id, MAX(created_at) as created_max')
                ->whereIn('family_id', $familyIds)
                ->groupBy('family_id')
                ->get();

            foreach ($awardByFamily as $row) {
                $this->mergeMaxTimestamp($familyActivityMap, (int) $row->family_id, $row->created_max);
            }
        }

        return [$kidActivityMap, $familyActivityMap];
    }

    private function resolveLastActivityAt(User $user, array $kidActivityMap, array $familyActivityMap): ?CarbonImmutable
    {
        if ($user->role === 'kid') {
            return $kidActivityMap[$user->id] ?? $user->created_at?->toImmutable();
        }

        if ($user->family_id) {
            return $familyActivityMap[$user->family_id] ?? $user->created_at?->toImmutable();
        }

        return $user->created_at?->toImmutable();
    }

    private function resolveTargetKid(User $parent, Collection $kidsByFamily, array $kidActivityMap): ?User
    {
        $kids = $kidsByFamily->get($parent->family_id, collect());
        if ($kids->isEmpty()) {
            return null;
        }

        return $kids
            ->sortBy(function (User $kid) use ($kidActivityMap) {
                $activity = $kidActivityMap[$kid->id] ?? $kid->created_at?->toImmutable();

                return $activity?->getTimestamp() ?? 0;
            })
            ->first();
    }

    private function mergeMaxTimestamp(array &$map, int $key, mixed ...$values): void
    {
        if ($key <= 0) {
            return;
        }

        foreach ($values as $value) {
            $timestamp = $this->asImmutable($value);
            if (! $timestamp) {
                continue;
            }

            if (! isset($map[$key]) || $timestamp->gt($map[$key])) {
                $map[$key] = $timestamp;
            }
        }
    }

    private function asImmutable(mixed $value): ?CarbonImmutable
    {
        if (! $value) {
            return null;
        }

        if ($value instanceof CarbonImmutable) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        try {
            return CarbonImmutable::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function alreadySentForActivity(User $user, string $activityDate): bool
    {
        $lastSentAt = $user->last_reengagement_sent_at;
        $lastActivityDate = $user->last_reengagement_activity_date?->toDateString();

        return $lastSentAt !== null && $lastActivityDate === $activityDate;
    }

    private function timezoneFor(User $user): string
    {
        return $user->preferredTimezone();
    }

    private function isDailyWindow(CarbonImmutable $localNow): bool
    {
        return $localNow->hour === 17 && $localNow->minute < 15;
    }

    private function preferredLocale(User $user): string
    {
        $raw = (string) ($user->last_locale ?? $user->family?->default_locale ?? config('app.locale', 'en'));
        $normalized = strtolower(substr($raw, 0, 2));

        if (in_array($normalized, ['lt', 'de'], true)) {
            return $normalized;
        }

        return 'en';
    }

    private function resolveSuggestion(User $user, CarbonImmutable $localNow): array
    {
        $seed = (int) sprintf('%u', crc32(sprintf('%d|%s', $user->id, $localNow->format('o-W'))));
        $index = $seed % count(self::SUGGESTIONS);

        return self::SUGGESTIONS[$index];
    }

    private function transForLocale(string $locale, string $key, array $replace = []): string
    {
        return __($key, $replace, $locale);
    }

    private function buildPrefillUrl(string $title, int $lemo, int $inactiveDays, ?int $childId = null): string
    {
        $params = [
            'create' => '1',
            'tab' => 'active',
            'title' => $title,
            'lemo' => (string) $lemo,
            'source' => 'reengagement_d'.$inactiveDays,
        ];

        if ($childId !== null && $childId > 0) {
            $params['child_id'] = (string) $childId;
        }

        return '/web-goals?'.http_build_query($params);
    }
}
