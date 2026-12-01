<?php

namespace App\Console\Commands;

use App\Models\AwardRedemption;
use App\Models\Goal;
use App\Models\User;
use App\Services\FirebasePushService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SendMidweekGoalSuggestions extends Command
{
    protected $signature = 'midweek-goal-suggestions:send
                            {family_id? : Optional family ID for targeted sending}
                            {--user_id= : Optional specific user ID}
                            {--force : Send immediately without Wednesday 18:00 local-time restriction}
                            {--dry-run : Print recipients but do not send push notifications}';

    protected $description = 'Send Wednesday evening goal nudges to recently active families that have no active goals.';

    private const CYCLE_START_WEEK = '2026-01-05';

    private const SUGGESTIONS = [
        [
            'week' => 1,
            'lemo' => 2,
            'lt' => [
                'goal_title' => '15 min skaitymo',
                'parent_body' => 'Šiuo metu nėra aktyvių tikslų. Siūlome: 15 min skaitymo (+2 🍋). Sukurti?',
                'kid_body' => 'Šiuo metu nėra aktyvių tikslų. Nauja misija: 15 min skaitymo (+2 🍋).',
            ],
            'en' => [
                'goal_title' => '15 minutes of reading',
                'parent_body' => 'There are no active goals right now. Suggested: 15 minutes of reading (+2 🍋). Create it?',
                'kid_body' => 'There are no active goals right now. New mission: 15 minutes of reading (+2 🍋).',
            ],
            'de' => [
                'goal_title' => '15 Minuten lesen',
                'parent_body' => 'Gerade gibt es keine aktiven Ziele. Vorschlag: 15 Minuten lesen (+2 🍋). Erstellen?',
                'kid_body' => 'Gerade gibt es keine aktiven Ziele. Neue Mission: 15 Minuten lesen (+2 🍋).',
            ],
        ],
        [
            'week' => 2,
            'lemo' => 2,
            'lt' => [
                'goal_title' => '20 min lauke',
                'parent_body' => 'Šiuo metu nėra aktyvių tikslų. Siūlome: 20 min lauke (+2 🍋). Sukurti?',
                'kid_body' => 'Šiuo metu nėra aktyvių tikslų. Nauja misija: 20 min lauke (+2 🍋).',
            ],
            'en' => [
                'goal_title' => '20 minutes outdoors',
                'parent_body' => 'There are no active goals right now. Suggested: 20 minutes outdoors (+2 🍋). Create it?',
                'kid_body' => 'There are no active goals right now. New mission: 20 minutes outdoors (+2 🍋).',
            ],
            'de' => [
                'goal_title' => '20 Minuten draußen',
                'parent_body' => 'Gerade gibt es keine aktiven Ziele. Vorschlag: 20 Minuten draußen (+2 🍋). Erstellen?',
                'kid_body' => 'Gerade gibt es keine aktiven Ziele. Neue Mission: 20 Minuten draußen (+2 🍋).',
            ],
        ],
        [
            'week' => 3,
            'lemo' => 2,
            'lt' => [
                'goal_title' => '10 min kambario tvarkos',
                'parent_body' => 'Šiuo metu nėra aktyvių tikslų. Siūlome: 10 min kambario tvarkos (+2 🍋). Sukurti?',
                'kid_body' => 'Šiuo metu nėra aktyvių tikslų. Nauja misija: 10 min kambario tvarkos (+2 🍋).',
            ],
            'en' => [
                'goal_title' => '10 minutes of room cleanup',
                'parent_body' => 'There are no active goals right now. Suggested: 10 minutes of room cleanup (+2 🍋). Create it?',
                'kid_body' => 'There are no active goals right now. New mission: 10 minutes of room cleanup (+2 🍋).',
            ],
            'de' => [
                'goal_title' => '10 Minuten Zimmer aufräumen',
                'parent_body' => 'Gerade gibt es keine aktiven Ziele. Vorschlag: 10 Minuten Zimmer aufräumen (+2 🍋). Erstellen?',
                'kid_body' => 'Gerade gibt es keine aktiven Ziele. Neue Mission: 10 Minuten Zimmer aufräumen (+2 🍋).',
            ],
        ],
        [
            'week' => 4,
            'lemo' => 3,
            'lt' => [
                'goal_title' => 'Padėti virtuvėje',
                'parent_body' => 'Šiuo metu nėra aktyvių tikslų. Siūlome: padėti virtuvėje (+3 🍋). Sukurti?',
                'kid_body' => 'Šiuo metu nėra aktyvių tikslų. Nauja misija: padėti virtuvėje (+3 🍋).',
            ],
            'en' => [
                'goal_title' => 'Help in the kitchen',
                'parent_body' => 'There are no active goals right now. Suggested: help in the kitchen (+3 🍋). Create it?',
                'kid_body' => 'There are no active goals right now. New mission: help in the kitchen (+3 🍋).',
            ],
            'de' => [
                'goal_title' => 'In der Küche helfen',
                'parent_body' => 'Gerade gibt es keine aktiven Ziele. Vorschlag: in der Küche helfen (+3 🍋). Erstellen?',
                'kid_body' => 'Gerade gibt es keine aktiven Ziele. Neue Mission: in der Küche helfen (+3 🍋).',
            ],
        ],
    ];

    public function handle(): int
    {
        $familyId = $this->argument('family_id') ? (int) $this->argument('family_id') : null;
        $userId = $this->option('user_id') ? (int) $this->option('user_id') : null;
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        $activeFamilyIds = $this->resolveActiveFamilyIds($familyId);

        if ($activeFamilyIds->isEmpty()) {
            $this->info('No recently active families found.');

            return self::SUCCESS;
        }

        $familiesWithLiveGoals = Goal::query()
            ->whereIn('family_id', $activeFamilyIds->all())
            ->whereIn('status', [Goal::STATUS_ACTIVE, Goal::STATUS_PENDING])
            ->distinct()
            ->pluck('family_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values();

        $eligibleFamilyIds = $activeFamilyIds
            ->diff($familiesWithLiveGoals)
            ->values();

        if ($eligibleFamilyIds->isEmpty()) {
            $this->info('No eligible families found (recently active families already have live goals).');

            return self::SUCCESS;
        }

        $users = User::query()
            ->whereIn('family_id', $eligibleFamilyIds->all())
            ->whereIn('role', ['parent', 'kid'])
            ->when($userId, fn ($query) => $query->where('id', $userId))
            ->with('family:id,default_locale')
            ->get();

        if ($users->isEmpty()) {
            $this->info('No users found for selected filters.');

            return self::SUCCESS;
        }

        $kidsByFamily = $users
            ->where('role', 'kid')
            ->groupBy('family_id')
            ->map(fn (Collection $collection) => $collection->pluck('id')->map(fn ($id) => (int) $id)->values());

        $pushService = app(FirebasePushService::class);

        $checked = 0;
        $eligible = 0;
        $sent = 0;
        $skippedByPrefs = 0;
        $skippedByTime = 0;
        $skippedByDuplicate = 0;

        foreach ($users as $user) {
            $checked++;

            if (! $user->notificationEnabled('push_enabled') || ! $user->notificationEnabled('push_reengagement_goal_suggestion')) {
                $skippedByPrefs++;

                continue;
            }

            $localNow = CarbonImmutable::now($this->timezoneFor($user));
            if (! $force && ! $this->isWednesdayWindow($localNow)) {
                $skippedByTime++;

                continue;
            }

            if (! $force && $this->alreadySentForLocalDate($user, $localNow)) {
                $skippedByDuplicate++;

                continue;
            }

            $locale = $this->preferredLocale($user);
            $suggestion = $this->resolveSuggestion($localNow);
            $content = $suggestion[$locale] ?? $suggestion['en'];
            $week = (int) $suggestion['week'];
            $lemo = (int) $suggestion['lemo'];
            $goalTitle = (string) ($content['goal_title'] ?? '');
            $body = (string) ($user->role === 'parent' ? $content['parent_body'] : $content['kid_body']);
            $title = $this->notificationTitle($locale, $user->role);

            $familyKidIds = $kidsByFamily->get($user->family_id, collect())->values();
            $singleChildId = $familyKidIds->count() === 1 ? (int) $familyKidIds->first() : null;
            $prefillChildId = $user->role === 'parent' ? $singleChildId : null;

            $url = $this->buildPrefillUrl(
                title: $goalTitle,
                lemo: $lemo,
                week: $week,
                childId: $prefillChildId
            );

            $data = [
                'type' => 'midweek_goal_suggestion',
                'screen' => $user->role === 'parent' ? 'family_goals' : 'goals',
                'tab' => 'active',
                'suggestion_week' => (string) $week,
                'lemo' => (string) $lemo,
                'url' => $url,
            ];

            if ($prefillChildId !== null) {
                $data['child_id'] = (string) $prefillChildId;
            }

            $eligible++;

            if ($dryRun) {
                $this->line(sprintf(
                    'DRY RUN -> user #%d (%s, %s): %s',
                    $user->id,
                    $user->role,
                    $locale,
                    $url
                ));

                continue;
            }

            $pushService->sendMidweekGoalSuggestion($user, $title, $body, $data);
            $sent++;
        }

        $this->info("Midweek suggestions checked: {$checked}");
        $this->info("Eligible users: {$eligible}");
        $this->info("Sent: {$sent}");
        $this->info("Skipped by prefs: {$skippedByPrefs}");
        $this->info("Skipped by time window: {$skippedByTime}");
        $this->info("Skipped as duplicate: {$skippedByDuplicate}");

        return self::SUCCESS;
    }

    private function resolveActiveFamilyIds(?int $familyId = null): Collection
    {
        $goalFamilyIds = Goal::query()
            ->whereNotNull('family_id')
            ->where(function ($query) {
                $query->where('created_at', '>=', now()->subDays(14))
                    ->orWhere('completed_at', '>=', now()->subDays(14))
                    ->orWhere('approved_at', '>=', now()->subDays(14));
            })
            ->when($familyId, fn ($query) => $query->where('family_id', $familyId))
            ->distinct()
            ->pluck('family_id');

        $awardFamilyIds = AwardRedemption::query()
            ->whereNotNull('family_id')
            ->where('created_at', '>=', now()->subDays(14))
            ->when($familyId, fn ($query) => $query->where('family_id', $familyId))
            ->distinct()
            ->pluck('family_id');

        return $goalFamilyIds
            ->merge($awardFamilyIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();
    }

    private function timezoneFor(User $user): string
    {
        return $user->preferredTimezone();
    }

    private function isWednesdayWindow(CarbonImmutable $localNow): bool
    {
        return $localNow->isWednesday() && $localNow->hour === 18 && $localNow->minute < 15;
    }

    private function alreadySentForLocalDate(User $user, CarbonImmutable $localNow): bool
    {
        $key = 'midweek_goal_suggestion_sent:'.$user->id.':'.$localNow->toDateString();

        return ! Cache::add($key, now()->toIso8601String(), $localNow->endOfDay()->addDays(1));
    }

    private function preferredLocale(User $user): string
    {
        $raw = (string) ($user->last_locale ?? $user->family?->default_locale ?? config('app.locale', 'en'));
        $normalized = strtolower(substr($raw, 0, 2));

        return in_array($normalized, ['lt', 'de'], true) ? $normalized : 'en';
    }

    private function notificationTitle(string $locale, string $role): string
    {
        return match ($locale) {
            'lt' => $role === 'parent' ? 'Laikas naujam tikslui' : 'Laikas naujai misijai',
            'de' => $role === 'parent' ? 'Zeit für ein neues Ziel' : 'Zeit für eine neue Mission',
            default => $role === 'parent' ? 'Time for a new goal' : 'Time for a new mission',
        };
    }

    private function resolveSuggestion(CarbonImmutable $localNow): array
    {
        $weekStart = $localNow->startOfWeek(CarbonImmutable::MONDAY);
        $anchor = CarbonImmutable::parse(self::CYCLE_START_WEEK, $localNow->getTimezone())
            ->startOfWeek(CarbonImmutable::MONDAY);

        $offset = $anchor->diffInWeeks($weekStart, false);
        $total = count(self::SUGGESTIONS);
        $index = (($offset % $total) + $total) % $total;

        return self::SUGGESTIONS[$index];
    }

    private function buildPrefillUrl(string $title, int $lemo, int $week, ?int $childId = null): string
    {
        $params = [
            'create' => '1',
            'title' => $title,
            'lemo' => (string) $lemo,
            'source' => sprintf('midweek_push_w%02d', $week),
        ];

        if ($childId !== null && $childId > 0) {
            $params['child_id'] = (string) $childId;
        }

        return '/web-goals?'.http_build_query($params);
    }
}
