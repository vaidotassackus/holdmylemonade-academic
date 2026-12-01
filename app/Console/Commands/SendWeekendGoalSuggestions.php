<?php

namespace App\Console\Commands;

use App\Models\Goal;
use App\Models\User;
use App\Services\FirebasePushService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendWeekendGoalSuggestions extends Command
{
    protected $signature = 'weekend-goal-suggestions:send
                            {family_id? : Optional family ID for targeted sending}
                            {--force : Send immediately without Friday 17:00 local-time restriction}
                            {--dry-run : Print recipients but do not send push notifications}';

    protected $description = 'Send Friday weekend goal suggestion pushes to active families (created at least one goal in last 14 days).';

    private const CYCLE_START_WEEK = '2026-01-05';

    private const SUGGESTIONS = [
        [
            'week' => 1,
            'lemo' => 2,
            'lt' => [
                'goal_title' => '20 min skaitymo',
                'parent_body' => 'Savaitgalio ideja: 20 min skaitymo (+2 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: 20 min skaitymo (+2 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => '20 minutes of reading',
                'parent_body' => 'Weekend idea: 20 minutes of reading (+2 🍋). Create goal?',
                'kid_body' => 'Weekend mission: 20 minutes of reading (+2 🍋). Create goal?',
            ],
        ],
        [
            'week' => 2,
            'lemo' => 3,
            'lt' => [
                'goal_title' => 'Sukurti LEGO modeli',
                'parent_body' => 'Savaitgalio ideja: sukurti LEGO modeli (+3 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: sukurk LEGO modeli (+3 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => 'Build a LEGO model',
                'parent_body' => 'Weekend idea: build a LEGO model (+3 🍋). Create goal?',
                'kid_body' => 'Weekend mission: build a LEGO model (+3 🍋). Create goal?',
            ],
        ],
        [
            'week' => 3,
            'lemo' => 2,
            'lt' => [
                'goal_title' => '15 min kambario tvarkos',
                'parent_body' => 'Savaitgalio ideja: 15 min kambario tvarkos (+2 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: 15 min kambario tvarkos (+2 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => '15 minutes of room cleanup',
                'parent_body' => 'Weekend idea: 15 minutes of room cleanup (+2 🍋). Create goal?',
                'kid_body' => 'Weekend mission: 15 minutes of room cleanup (+2 🍋). Create goal?',
            ],
        ],
        [
            'week' => 4,
            'lemo' => 3,
            'lt' => [
                'goal_title' => '30 min lauke',
                'parent_body' => 'Savaitgalio ideja: 30 min lauke (+3 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: 30 min lauke (+3 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => '30 minutes outdoors',
                'parent_body' => 'Weekend idea: 30 minutes outdoors (+3 🍋). Create goal?',
                'kid_body' => 'Weekend mission: 30 minutes outdoors (+3 🍋). Create goal?',
            ],
        ],
        [
            'week' => 5,
            'lemo' => 2,
            'lt' => [
                'goal_title' => 'Padeti virtuveje',
                'parent_body' => 'Savaitgalio ideja: padeti virtuveje (+2 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: padek virtuveje (+2 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => 'Help in the kitchen',
                'parent_body' => 'Weekend idea: help in the kitchen (+2 🍋). Create goal?',
                'kid_body' => 'Weekend mission: help in the kitchen (+2 🍋). Create goal?',
            ],
        ],
        [
            'week' => 6,
            'lemo' => 2,
            'lt' => [
                'goal_title' => 'Nupiesti piesini',
                'parent_body' => 'Savaitgalio ideja: nupiesti piesini (+2 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: nupiesk piesini (+2 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => 'Draw a picture',
                'parent_body' => 'Weekend idea: draw a picture (+2 🍋). Create goal?',
                'kid_body' => 'Weekend mission: draw a picture (+2 🍋). Create goal?',
            ],
        ],
        [
            'week' => 7,
            'lemo' => 2,
            'lt' => [
                'goal_title' => 'Stalo zaidimas su seima',
                'parent_body' => 'Savaitgalio ideja: stalo zaidimas su seima (+2 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: stalo zaidimas su seima (+2 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => 'Play a board game with family',
                'parent_body' => 'Weekend idea: play a board game with family (+2 🍋). Create goal?',
                'kid_body' => 'Weekend mission: play a board game with family (+2 🍋). Create goal?',
            ],
        ],
        [
            'week' => 8,
            'lemo' => 2,
            'lt' => [
                'goal_title' => 'Sutvarkyti mokymosi kampa',
                'parent_body' => 'Savaitgalio ideja: sutvarkyti mokymosi kampa (+2 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: sutvarkyk mokymosi kampa (+2 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => 'Organize your study corner',
                'parent_body' => 'Weekend idea: organize your study corner (+2 🍋). Create goal?',
                'kid_body' => 'Weekend mission: organize your study corner (+2 🍋). Create goal?',
            ],
        ],
        [
            'week' => 9,
            'lemo' => 2,
            'lt' => [
                'goal_title' => 'Padaryti gera darba namuose',
                'parent_body' => 'Savaitgalio ideja: padaryti gera darba namuose (+2 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: padaryk gera darba namuose (+2 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => 'Do one kind act at home',
                'parent_body' => 'Weekend idea: do one kind act at home (+2 🍋). Create goal?',
                'kid_body' => 'Weekend mission: do one kind act at home (+2 🍋). Create goal?',
            ],
        ],
        [
            'week' => 10,
            'lemo' => 3,
            'lt' => [
                'goal_title' => '20 min pasivaiksciojimo gamtoje',
                'parent_body' => 'Savaitgalio ideja: 20 min pasivaiksciojimo gamtoje (+3 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: 20 min pasivaiksciojimo gamtoje (+3 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => '20-minute nature walk',
                'parent_body' => 'Weekend idea: 20-minute nature walk (+3 🍋). Create goal?',
                'kid_body' => 'Weekend mission: 20-minute nature walk (+3 🍋). Create goal?',
            ],
        ],
        [
            'week' => 11,
            'lemo' => 3,
            'lt' => [
                'goal_title' => 'Susiplanuoti 3 kitos savaites tikslus',
                'parent_body' => 'Savaitgalio ideja: susiplanuoti 3 kitos savaites tikslus (+3 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: susiplanuok 3 kitos savaites tikslus (+3 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => 'Plan 3 goals for next week',
                'parent_body' => 'Weekend idea: plan 3 goals for next week (+3 🍋). Create goal?',
                'kid_body' => 'Weekend mission: plan 3 goals for next week (+3 🍋). Create goal?',
            ],
        ],
        [
            'week' => 12,
            'lemo' => 3,
            'lt' => [
                'goal_title' => '1 valanda be ekranu',
                'parent_body' => 'Savaitgalio ideja: 1 valanda be ekranu (+3 🍋). Sukurti tiksla?',
                'kid_body' => 'Savaitgalio misija: 1 valanda be ekranu (+3 🍋). Sukurti tiksla?',
            ],
            'en' => [
                'goal_title' => '1 hour without screens',
                'parent_body' => 'Weekend idea: 1 hour without screens (+3 🍋). Create goal?',
                'kid_body' => 'Weekend mission: 1 hour without screens (+3 🍋). Create goal?',
            ],
        ],
    ];

    public function handle(): int
    {
        $familyId = $this->argument('family_id') ? (int) $this->argument('family_id') : null;
        $force = (bool) $this->option('force');
        $dryRun = (bool) $this->option('dry-run');

        $activeFamilyIds = Goal::query()
            ->whereNotNull('family_id')
            ->where('created_at', '>=', now()->subDays(14))
            ->when($familyId, fn ($query) => $query->where('family_id', $familyId))
            ->distinct()
            ->pluck('family_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values();

        if ($activeFamilyIds->isEmpty()) {
            $this->info('No active families found (no goals created in last 14 days).');

            return self::SUCCESS;
        }

        $users = User::query()
            ->whereIn('family_id', $activeFamilyIds->all())
            ->whereIn('role', ['parent', 'kid'])
            ->with('family:id,default_locale')
            ->get();

        $kidsByFamily = $users
            ->where('role', 'kid')
            ->groupBy('family_id')
            ->map(fn ($collection) => $collection->pluck('id')->map(fn ($id) => (int) $id)->values());

        $pushService = app(FirebasePushService::class);

        $checked = 0;
        $eligible = 0;
        $sent = 0;
        $skippedByPrefs = 0;
        $skippedByTime = 0;
        $skippedByDuplicate = 0;

        foreach ($users as $user) {
            $checked++;

            if (! $user->notificationEnabled('push_enabled') || ! $user->notificationEnabled('push_weekly_summary')) {
                $skippedByPrefs++;

                continue;
            }

            $localNow = CarbonImmutable::now($this->timezoneFor($user));
            if (! $force && ! $this->isFridayWindow($localNow)) {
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
                'type' => 'weekend_goal_suggestion',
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

            $pushService->sendWeekendGoalSuggestion($user, $title, $body, $data);
            $sent++;
        }

        $this->info("Weekend suggestions checked: {$checked}");
        $this->info("Eligible users: {$eligible}");
        $this->info("Sent: {$sent}");
        $this->info("Skipped by prefs: {$skippedByPrefs}");
        $this->info("Skipped by time window: {$skippedByTime}");
        $this->info("Skipped as duplicate: {$skippedByDuplicate}");

        return self::SUCCESS;
    }

    private function timezoneFor(User $user): string
    {
        return $user->preferredTimezone();
    }

    private function isFridayWindow(CarbonImmutable $localNow): bool
    {
        return $localNow->isFriday() && $localNow->hour === 17 && $localNow->minute < 15;
    }

    private function alreadySentForLocalDate(User $user, CarbonImmutable $localNow): bool
    {
        $key = 'weekend_goal_suggestion_sent:'.$user->id.':'.$localNow->toDateString();

        return ! Cache::add($key, now()->toIso8601String(), $localNow->endOfDay()->addDays(2));
    }

    private function preferredLocale(User $user): string
    {
        $raw = (string) ($user->last_locale ?? $user->family?->default_locale ?? config('app.locale', 'en'));
        $normalized = strtolower(substr($raw, 0, 2));

        return $normalized === 'lt' ? 'lt' : 'en';
    }

    private function notificationTitle(string $locale, string $role): string
    {
        if ($locale === 'lt') {
            return $role === 'parent'
                ? 'Savaitgalio ideja'
                : 'Savaitgalio misija';
        }

        return $role === 'parent'
            ? 'Weekend idea'
            : 'Weekend mission';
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
            'source' => sprintf('weekend_push_w%02d', $week),
        ];

        if ($childId !== null && $childId > 0) {
            $params['child_id'] = (string) $childId;
        }

        return '/web-goals?'.http_build_query($params);
    }
}
