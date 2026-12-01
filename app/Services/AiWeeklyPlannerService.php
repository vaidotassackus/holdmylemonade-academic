<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\Streak;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AiWeeklyPlannerService
{
    private const DEFAULT_GOALS_PER_KID = 2;

    private const DEFAULT_PLAN_COUNT = 3;

    private const MAX_GOALS_PER_KID = 4;

    private const DEFAULT_POPULATION_SIZE = 48;

    private const DEFAULT_GENERATIONS = 24;

    private const ELITE_COUNT = 6;

    private const MAX_CANDIDATES_PER_KID = 18;

    private const VALID_FOCUS_MODES = ['balanced', 'recovery', 'challenge', 'streak'];

    private const VALID_WEEK_INTENSITIES = ['light', 'normal', 'push'];

    private const VALID_LOCALES = ['en', 'lt', 'de'];

    private static array $catalogCache = [];

    public function buildForParent(User $parent, array $options = []): array
    {
        if ($parent->role !== 'parent' || ! $parent->family_id) {
            return $this->emptyResult();
        }

        $focus = $this->sanitizeFocus($options['focus'] ?? null);
        $weekIntensity = $this->sanitizeWeekIntensity($options['week_intensity'] ?? null);
        $goalsPerKid = $this->sanitizeGoalsPerKid($options['goals_per_kid'] ?? null);
        $planCount = max(1, min(5, (int) ($options['plan_count'] ?? self::DEFAULT_PLAN_COUNT)));
        $locale = $this->sanitizeLocale($options['locale'] ?? app()->getLocale());
        $lockedCandidateIds = $this->sanitizeLockedCandidateIds($options['locked_candidate_ids'] ?? []);

        $allKids = User::query()
            ->where('family_id', $parent->family_id)
            ->where('role', 'kid')
            ->orderBy('name')
            ->get(['id', 'name']);

        $selectedKidIds = $this->sanitizeKidIds($options['selected_kid_ids'] ?? []);
        $kids = $allKids;
        if ($selectedKidIds !== []) {
            $kids = $allKids->whereIn('id', $selectedKidIds)->values();
        }

        if ($kids->isEmpty()) {
            return array_merge($this->emptyResult(), [
                'focus' => $focus,
                'week_intensity' => $weekIntensity,
                'goals_per_kid' => $goalsPerKid,
                'locked_candidate_ids' => $lockedCandidateIds,
                'selected_kid_ids' => [],
                'available_kids' => $allKids->map(fn (User $kid) => [
                    'id' => (int) $kid->id,
                    'name' => (string) $kid->name,
                    'selected' => false,
                ])->values()->all(),
                'has_kids' => false,
                'weekly_session' => $this->buildWeeklySession($locale, $focus, $weekIntensity, []),
            ]);
        }

        $seed = (int) ($options['seed'] ?? $this->defaultSeed($parent, $focus, $goalsPerKid, $kids, $weekIntensity, $lockedCandidateIds));
        mt_srand($seed);

        $catalog = $this->loadCatalog($locale);
        $goals = Goal::query()
            ->where('family_id', $parent->family_id)
            ->orderByDesc('created_at')
            ->get([
                'id',
                'child_id',
                'title',
                'description',
                'target_lemo',
                'status',
                'created_at',
                'completed_at',
            ])
            ->groupBy('child_id');

        $streaks = Streak::query()
            ->whereIn('user_id', $kids->pluck('id'))
            ->get(['user_id', 'current_streak', 'last_completion_date'])
            ->keyBy('user_id');

        $profiles = [];
        $candidatePools = [];
        $candidatePoolSize = 0;

        foreach ($kids as $kid) {
            $profile = $this->buildKidProfile(
                $kid,
                $goals->get($kid->id, collect()),
                $streaks->get($kid->id),
                $catalog
            );

            $profiles[$kid->id] = $profile;
            $candidatePools[$kid->id] = $this->buildCandidatePool($kid, $profile, $catalog, $focus, $weekIntensity, $locale);
            $candidatePoolSize += count($candidatePools[$kid->id]);
        }

        if ($candidatePoolSize === 0) {
            return array_merge($this->emptyResult(), [
                'focus' => $focus,
                'week_intensity' => $weekIntensity,
                'goals_per_kid' => $goalsPerKid,
                'locked_candidate_ids' => $lockedCandidateIds,
                'selected_kid_ids' => $kids->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'available_kids' => $allKids->map(fn (User $kid) => [
                    'id' => (int) $kid->id,
                    'name' => (string) $kid->name,
                    'selected' => $selectedKidIds === [] || in_array((int) $kid->id, $selectedKidIds, true),
                ])->values()->all(),
                'has_kids' => true,
                'weekly_session' => $this->buildWeeklySession($locale, $focus, $weekIntensity, array_values($profiles)),
            ]);
        }

        $plans = $this->runEvolution(
            kids: $kids,
            profiles: $profiles,
            candidatePools: $candidatePools,
            goalsPerKid: $goalsPerKid,
            planCount: $planCount,
            focus: $focus,
            weekIntensity: $weekIntensity,
            lockedCandidateIds: $lockedCandidateIds
        );
        $baselines = $this->buildBaselines(
            kids: $kids,
            profiles: $profiles,
            candidatePools: $candidatePools,
            goalsPerKid: $goalsPerKid,
            bestPlanScore: (float) ($plans[0]['score'] ?? 0),
            weekIntensity: $weekIntensity,
            lockedCandidateIds: $lockedCandidateIds
        );

        $familySnapshot = [
            'kids' => $kids->count(),
            'active_goals' => (int) $goals->flatten(1)->where('status', Goal::STATUS_ACTIVE)->count(),
            'pending_goals' => (int) $goals->flatten(1)->where('status', Goal::STATUS_PENDING)->count(),
            'completed_30d' => (int) $goals->flatten(1)
                ->where('status', Goal::STATUS_COMPLETED)
                ->filter(fn (Goal $goal) => $goal->completed_at && $goal->completed_at->gte(now()->subDays(30)))
                ->count(),
        ];

        return [
            'focus' => $focus,
            'week_intensity' => $weekIntensity,
            'goals_per_kid' => $goalsPerKid,
            'locked_candidate_ids' => $lockedCandidateIds,
            'selected_kid_ids' => $kids->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'available_kids' => $allKids->map(fn (User $kid) => [
                'id' => (int) $kid->id,
                'name' => (string) $kid->name,
                'selected' => $selectedKidIds === [] || in_array((int) $kid->id, $selectedKidIds, true),
            ])->values()->all(),
            'available_focus_modes' => $this->availableFocusModes($locale),
            'available_week_intensities' => $this->availableWeekIntensities($locale),
            'available_goal_counts' => [1, 2, 3, 4],
            'has_kids' => true,
            'algorithm' => [
                'name' => 'Genetic Weekly Planner',
                'population_size' => self::DEFAULT_POPULATION_SIZE,
                'generations' => self::DEFAULT_GENERATIONS,
                'candidate_pool_size' => $candidatePoolSize,
                'seed' => $seed,
            ],
            'fitness_model' => [
                'formula' => 'score = 0.52*fit + 0.14*diversity + 0.14*fairness + 0.12*streak_support + 0.08*novelty - 0.12*duplicate_penalty - 0.18*overload_penalty',
                'weights' => [
                    ['key' => 'fit', 'weight' => 0.52, 'description' => $this->plannerText($locale, 'weight.fit')],
                    ['key' => 'diversity', 'weight' => 0.14, 'description' => $this->plannerText($locale, 'weight.diversity')],
                    ['key' => 'fairness', 'weight' => 0.14, 'description' => $this->plannerText($locale, 'weight.fairness')],
                    ['key' => 'streak_support', 'weight' => 0.12, 'description' => $this->plannerText($locale, 'weight.streak_support')],
                    ['key' => 'novelty', 'weight' => 0.08, 'description' => $this->plannerText($locale, 'weight.novelty')],
                    ['key' => 'duplicate_penalty', 'weight' => -0.12, 'description' => $this->plannerText($locale, 'weight.duplicate_penalty')],
                    ['key' => 'overload_penalty', 'weight' => -0.18, 'description' => $this->plannerText($locale, 'weight.overload_penalty')],
                ],
                'baseline_methods' => [
                    ['key' => 'random', 'description' => $this->plannerText($locale, 'baseline.random.summary')],
                    ['key' => 'greedy', 'description' => $this->plannerText($locale, 'baseline.greedy.summary')],
                    ['key' => 'genetic', 'description' => $this->plannerText($locale, 'baseline.genetic.summary')],
                ],
            ],
            'baselines' => $baselines,
            'family_snapshot' => $familySnapshot,
            'kid_profiles' => array_values($profiles),
            'weekly_session' => $this->buildWeeklySession($locale, $focus, $weekIntensity, array_values($profiles), count($lockedCandidateIds)),
            'plans' => $plans,
        ];
    }

    public function applyPlanForParent(User $parent, array $options = []): array
    {
        if ($parent->role !== 'parent' || ! $parent->family_id) {
            throw new InvalidArgumentException('Only parents with a family can apply a plan.');
        }

        $rank = max(1, (int) ($options['rank'] ?? 0));
        $planner = $this->buildForParent($parent, [
            'focus' => $options['focus'] ?? null,
            'week_intensity' => $options['week_intensity'] ?? null,
            'goals_per_kid' => $options['goals_per_kid'] ?? null,
            'selected_kid_ids' => $options['selected_kid_ids'] ?? [],
            'locked_candidate_ids' => $options['locked_candidate_ids'] ?? [],
            'locale' => $options['locale'] ?? app()->getLocale(),
            'seed' => $options['seed'] ?? null,
            'plan_count' => max(self::DEFAULT_PLAN_COUNT, $rank),
        ]);

        $plan = collect($planner['plans'] ?? [])
            ->first(fn (array $entry) => (int) ($entry['rank'] ?? 0) === $rank);

        if (! $plan) {
            throw new InvalidArgumentException('Requested plan was not found.');
        }

        $createdGoals = [];
        DB::transaction(function () use ($parent, $plan, &$createdGoals) {
            foreach (($plan['kids'] ?? []) as $kidPlan) {
                $childId = (int) ($kidPlan['id'] ?? 0);
                if ($childId <= 0) {
                    continue;
                }

                foreach (($kidPlan['items'] ?? []) as $item) {
                    $createdGoals[] = Goal::create([
                        'family_id' => (int) $parent->family_id,
                        'child_id' => $childId,
                        'title' => (string) ($item['title'] ?? ''),
                        'description' => (string) ($item['description'] ?? ''),
                        'target_lemo' => (int) ($item['target_lemo'] ?? 1),
                        'progress_lemo' => 0,
                        'status' => Goal::STATUS_ACTIVE,
                        'created_by' => (int) $parent->id,
                        'approved_by' => (int) $parent->id,
                        'approved_at' => now(),
                    ]);
                }
            }
        });

        $pushService = app(FirebasePushService::class);
        $kids = User::query()
            ->whereIn('id', collect($createdGoals)->pluck('child_id')->unique()->all())
            ->get()
            ->keyBy('id');

        foreach ($createdGoals as $goal) {
            $child = $kids->get((int) $goal->child_id);
            if (! $child) {
                continue;
            }

            if ($child->notificationEnabled('push_enabled') && $child->notificationEnabled('push_goal_created')) {
                $pushService->sendGoalCreatedForKid($child, $goal, $parent);
            }
        }

        return [
            'plan' => $plan,
            'created_count' => count($createdGoals),
            'goals' => collect($createdGoals)
                ->map(fn (Goal $goal) => $goal->loadMissing('child:id,name'))
                ->all(),
        ];
    }

    private function emptyResult(): array
    {
        return [
            'focus' => self::VALID_FOCUS_MODES[0],
            'week_intensity' => 'normal',
            'goals_per_kid' => self::DEFAULT_GOALS_PER_KID,
            'locked_candidate_ids' => [],
            'selected_kid_ids' => [],
            'available_kids' => [],
            'available_focus_modes' => $this->availableFocusModes($this->sanitizeLocale(app()->getLocale())),
            'available_week_intensities' => $this->availableWeekIntensities($this->sanitizeLocale(app()->getLocale())),
            'available_goal_counts' => [1, 2, 3, 4],
            'has_kids' => false,
            'algorithm' => [
                'name' => 'Genetic Weekly Planner',
                'population_size' => self::DEFAULT_POPULATION_SIZE,
                'generations' => self::DEFAULT_GENERATIONS,
                'candidate_pool_size' => 0,
                'seed' => null,
            ],
            'fitness_model' => [
                'formula' => '',
                'weights' => [],
                'baseline_methods' => [],
            ],
            'baselines' => [],
            'family_snapshot' => [
                'kids' => 0,
                'active_goals' => 0,
                'pending_goals' => 0,
                'completed_30d' => 0,
            ],
            'kid_profiles' => [],
            'weekly_session' => $this->buildWeeklySession(app()->getLocale(), 'balanced', 'normal', []),
            'plans' => [],
        ];
    }

    private function sanitizeFocus(?string $focus): string
    {
        return in_array($focus, self::VALID_FOCUS_MODES, true) ? $focus : 'balanced';
    }

    private function sanitizeWeekIntensity(?string $weekIntensity): string
    {
        return in_array($weekIntensity, self::VALID_WEEK_INTENSITIES, true) ? $weekIntensity : 'normal';
    }

    private function sanitizeLocale(?string $locale): string
    {
        return in_array($locale, self::VALID_LOCALES, true) ? $locale : 'en';
    }

    private function sanitizeGoalsPerKid(mixed $rawValue): int
    {
        $value = (int) $rawValue;

        return max(1, min(self::MAX_GOALS_PER_KID, $value ?: self::DEFAULT_GOALS_PER_KID));
    }

    private function sanitizeKidIds(array $rawIds): array
    {
        return collect($rawIds)
            ->map(fn ($value) => (int) $value)
            ->filter(fn ($value) => $value > 0)
            ->unique()
            ->values()
            ->all();
    }

    private function sanitizeLockedCandidateIds(array $rawIds): array
    {
        return collect($rawIds)
            ->filter(fn ($value) => is_string($value) && str_contains($value, ':'))
            ->map(fn (string $value) => trim($value))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function defaultSeed(User $parent, string $focus, int $goalsPerKid, Collection $kids, string $weekIntensity, array $lockedCandidateIds): int
    {
        return abs(crc32(implode('|', [
            (string) $parent->family_id,
            $focus,
            $weekIntensity,
            (string) $goalsPerKid,
            now()->toDateString(),
            $kids->pluck('id')->implode(','),
            implode(',', $lockedCandidateIds),
        ])));
    }

    private function loadCatalog(string $locale): array
    {
        if (isset(self::$catalogCache[$locale])) {
            return self::$catalogCache[$locale];
        }

        $path = resource_path("js/data/goalSuggestions.{$locale}.json");
        if (! file_exists($path)) {
            $path = resource_path('js/data/goalSuggestions.en.json');
        }

        $decoded = json_decode(file_get_contents($path) ?: '[]', true);
        $categories = [];
        $allSuggestions = [];

        foreach (($decoded['categories'] ?? []) as $category) {
            $categoryId = (string) ($category['id'] ?? '');
            $categoryLabel = (string) ($category['label'] ?? $categoryId);
            $categoryEmoji = (string) ($category['emoji'] ?? '•');

            $keywords = [];
            $suggestions = [];

            foreach (($category['suggestions'] ?? []) as $index => $suggestion) {
                $tokens = $this->tokenize(implode(' ', [
                    (string) ($suggestion['title'] ?? ''),
                    (string) ($suggestion['description'] ?? ''),
                ]));

                $entry = [
                    'id' => "{$categoryId}:{$index}",
                    'category_id' => $categoryId,
                    'category_label' => $categoryLabel,
                    'category_emoji' => $categoryEmoji,
                    'title' => (string) ($suggestion['title'] ?? ''),
                    'description' => (string) ($suggestion['description'] ?? ''),
                    'target_lemo' => (int) ($suggestion['target_lemo'] ?? 1),
                    'tokens' => $tokens,
                    'is_habit_style' => $this->isHabitStyle($tokens),
                ];

                $keywords = array_merge($keywords, $tokens);
                $suggestions[] = $entry;
                $allSuggestions[] = $entry;
            }

            $categories[$categoryId] = [
                'id' => $categoryId,
                'label' => $categoryLabel,
                'emoji' => $categoryEmoji,
                'keywords' => array_values(array_unique($keywords)),
                'suggestions' => $suggestions,
            ];
        }

        return self::$catalogCache[$locale] = [
            'categories' => $categories,
            'all_suggestions' => $allSuggestions,
        ];
    }

    private function buildKidProfile(User $kid, Collection $goals, ?Streak $streak, array $catalog): array
    {
        $completedGoals = $goals->where('status', Goal::STATUS_COMPLETED)->values();
        $activeGoals = $goals->where('status', Goal::STATUS_ACTIVE)->values();
        $pendingGoals = $goals->where('status', Goal::STATUS_PENDING)->values();
        $recentCompletedGoals = $completedGoals
            ->filter(fn (Goal $goal) => $goal->completed_at && $goal->completed_at->gte(now()->subDays(45)))
            ->values();

        $classifiedCompleted = $completedGoals
            ->map(function (Goal $goal) use ($catalog) {
                return $this->classifyTextToCategory(
                    implode(' ', [(string) $goal->title, (string) ($goal->description ?? '')]),
                    $catalog
                );
            })
            ->filter();

        $completionRate = $goals->count() > 0
            ? round($completedGoals->count() / max(1, $goals->count()), 2)
            : 0.0;

        $completedTargetAverage = $completedGoals->avg('target_lemo');
        $recentCompletedTargetAverage = $recentCompletedGoals->avg('target_lemo');

        $recommendedTargetLemo = $this->clamp(
            (int) round(($recentCompletedTargetAverage ?: $completedTargetAverage ?: 4)
                + ($completionRate >= 0.7 ? 1 : 0)
                - ($completionRate > 0 && $completionRate <= 0.4 ? 1 : 0)
                - ($activeGoals->count() >= 3 ? 1 : 0)),
            1,
            10
        );

        $goalDurations = $completedGoals
            ->filter(fn (Goal $goal) => $goal->created_at && $goal->completed_at)
            ->map(fn (Goal $goal) => max(0, $goal->created_at->diffInDays($goal->completed_at)));

        $lastCompletionDate = $streak?->last_completion_date?->toDateString();
        $daysSinceCompletion = $lastCompletionDate
            ? now()->startOfDay()->diffInDays($streak->last_completion_date->startOfDay())
            : null;

        return [
            'kid_id' => (int) $kid->id,
            'name' => (string) $kid->name,
            'active_goal_count' => $activeGoals->count(),
            'pending_goal_count' => $pendingGoals->count(),
            'completed_total' => $completedGoals->count(),
            'completed_30d' => $completedGoals
                ->filter(fn (Goal $goal) => $goal->completed_at && $goal->completed_at->gte(now()->subDays(30)))
                ->count(),
            'completion_rate' => $completionRate,
            'recommended_target_lemo' => $recommendedTargetLemo,
            'average_completion_days' => $goalDurations->count() ? (int) round($goalDurations->avg()) : null,
            'current_streak' => (int) ($streak?->current_streak ?? 0),
            'last_completion_date' => $lastCompletionDate,
            'days_since_completion' => $daysSinceCompletion,
            'needs_routine_support' => $daysSinceCompletion === null || $daysSinceCompletion >= 2 || (int) ($streak?->current_streak ?? 0) < 3,
            'category_counts' => $classifiedCompleted->countBy()->all(),
            'active_goal_tokens' => $activeGoals
                ->flatMap(fn (Goal $goal) => $this->tokenize(implode(' ', [(string) $goal->title, (string) ($goal->description ?? '')])))
                ->values()
                ->all(),
            'recent_goal_titles' => $goals
                ->take(10)
                ->map(fn (Goal $goal) => $this->normalize((string) $goal->title))
                ->filter()
                ->values()
                ->all(),
            'completed_goal_texts' => $completedGoals
                ->take(12)
                ->map(fn (Goal $goal) => implode(' ', [(string) $goal->title, (string) ($goal->description ?? '')]))
                ->values()
                ->all(),
        ];
    }

    private function classifyTextToCategory(string $text, array $catalog): ?string
    {
        $tokens = $this->tokenize($text);
        $bestCategory = null;
        $bestScore = 0.0;

        foreach ($catalog['categories'] as $category) {
            $score = $this->jaccard($tokens, $category['keywords']);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCategory = $category['id'];
            }
        }

        return $bestScore >= 0.08 ? $bestCategory : null;
    }

    private function buildCandidatePool(User $kid, array $profile, array $catalog, string $focus, string $weekIntensity, string $locale): array
    {
        $candidates = [];

        foreach ($catalog['all_suggestions'] as $suggestion) {
            $scored = $this->scoreCandidateForKid($kid, $profile, $suggestion, $focus, $weekIntensity, $locale);
            if ($scored === null) {
                continue;
            }

            $candidates[] = $scored;
        }

        usort($candidates, fn (array $left, array $right) => $right['base_score'] <=> $left['base_score']);

        return array_slice($candidates, 0, self::MAX_CANDIDATES_PER_KID);
    }

    private function scoreCandidateForKid(User $kid, array $profile, array $suggestion, string $focus, string $weekIntensity, string $locale): ?array
    {
        $normalizedTitle = $this->normalize($suggestion['title']);
        $recentTitles = $profile['recent_goal_titles'];
        $isRecentDuplicate = in_array($normalizedTitle, $recentTitles, true);

        $textSimilarity = collect($profile['completed_goal_texts'])
            ->map(fn (string $text) => $this->jaccard($suggestion['tokens'], $this->tokenize($text)))
            ->max() ?? 0.0;

        $categoryCount = (int) ($profile['category_counts'][$suggestion['category_id']] ?? 0);
        $categoryAffinity = $profile['completed_total'] > 0
            ? min(1.0, $categoryCount / max(1, $profile['completed_total']))
            : 0.0;

        $difficultyGap = abs($suggestion['target_lemo'] - $profile['recommended_target_lemo']);
        $difficultyFit = max(0.0, 1 - ($difficultyGap / 8));

        $novelty = $isRecentDuplicate ? 0.05 : 1.0;
        $habitFit = $suggestion['is_habit_style'] && $profile['needs_routine_support'] ? 1.0 : 0.3;
        $loadPenalty = ($profile['active_goal_count'] >= 3 && $suggestion['target_lemo'] > $profile['recommended_target_lemo'] + 1)
            ? 0.22
            : 0.0;
        $loadPenalty += $this->weekIntensityLoadPenalty($suggestion, $profile, $weekIntensity);

        $focusBoost = match ($focus) {
            'recovery' => $this->recoveryBoost($suggestion, $profile),
            'challenge' => $this->challengeBoost($suggestion, $profile),
            'streak' => $this->streakBoost($suggestion, $profile),
            default => 0.08 * ($categoryCount === 0 ? 1 : 0),
        };
        $intensityBoost = $this->weekIntensityBoost($suggestion, $profile, $weekIntensity);

        $baseScore = (
            ($difficultyFit * 0.34)
            + ($textSimilarity * 0.18)
            + ($categoryAffinity * 0.16)
            + ($novelty * 0.16)
            + ($habitFit * 0.08)
            + $focusBoost
            + $intensityBoost
        ) - $loadPenalty;

        if ($baseScore <= 0.05) {
            return null;
        }

        $reasonParts = [];
        if ($difficultyFit >= 0.7) {
            $reasonParts[] = $this->plannerText($locale, 'reason.difficulty_fit');
        }
        if ($categoryCount > 0) {
            $reasonParts[] = $this->plannerText($locale, 'reason.matches_category', ['category' => $suggestion['category_label']]);
        } elseif (! $isRecentDuplicate) {
            $reasonParts[] = $this->plannerText($locale, 'reason.adds_variety');
        }
        if ($suggestion['is_habit_style'] && $profile['needs_routine_support']) {
            $reasonParts[] = $this->plannerText($locale, 'reason.supports_consistency');
        }
        if ($focus === 'challenge' && $suggestion['target_lemo'] >= $profile['recommended_target_lemo']) {
            $reasonParts[] = $this->plannerText($locale, 'reason.challenge_push');
        }
        if ($weekIntensity === 'light' && $suggestion['target_lemo'] <= $profile['recommended_target_lemo']) {
            $reasonParts[] = $this->plannerText($locale, 'reason.light_week');
        }
        if ($weekIntensity === 'push' && $suggestion['target_lemo'] >= $profile['recommended_target_lemo']) {
            $reasonParts[] = $this->plannerText($locale, 'reason.small_stretch');
        }

        return [
            'id' => "{$kid->id}:{$suggestion['id']}",
            'kid_id' => (int) $kid->id,
            'title' => $suggestion['title'],
            'description' => $suggestion['description'],
            'target_lemo' => (int) $suggestion['target_lemo'],
            'category_id' => $suggestion['category_id'],
            'category_label' => $suggestion['category_label'],
            'category_emoji' => $suggestion['category_emoji'],
            'is_habit_style' => (bool) $suggestion['is_habit_style'],
            'base_score' => round($this->clamp($baseScore, 0.0, 1.0), 4),
            'reason' => implode(', ', array_unique($reasonParts)),
            'score_components' => [
                'difficulty_fit' => round($difficultyFit, 3),
                'category_affinity' => round($categoryAffinity, 3),
                'novelty' => round($novelty, 3),
                'habit_fit' => round($habitFit, 3),
            ],
            'create_href' => route('goals.parent', [
                'create' => 1,
                'child_id' => (int) $kid->id,
                'title' => $suggestion['title'],
                'description' => $suggestion['description'],
                'target_lemo' => (int) $suggestion['target_lemo'],
                'source' => 'ai_planner',
            ]),
        ];
    }

    private function recoveryBoost(array $suggestion, array $profile): float
    {
        $boost = 0.0;

        if ($suggestion['target_lemo'] <= $profile['recommended_target_lemo'] + 1) {
            $boost += 0.14;
        }

        if (in_array($suggestion['category_id'], ['routines', 'chores', 'health'], true)) {
            $boost += 0.08;
        }

        if ($suggestion['is_habit_style']) {
            $boost += 0.05;
        }

        return $boost;
    }

    private function challengeBoost(array $suggestion, array $profile): float
    {
        $boost = 0.0;

        if ($suggestion['target_lemo'] >= $profile['recommended_target_lemo'] + 1
            && $suggestion['target_lemo'] <= $profile['recommended_target_lemo'] + 4) {
            $boost += 0.16;
        }

        if (($profile['category_counts'][$suggestion['category_id']] ?? 0) === 0) {
            $boost += 0.05;
        }

        return $boost;
    }

    private function streakBoost(array $suggestion, array $profile): float
    {
        $boost = 0.0;

        if (in_array($suggestion['category_id'], ['routines', 'health'], true)) {
            $boost += 0.12;
        }

        if ($suggestion['is_habit_style']) {
            $boost += 0.12;
        }

        if ($profile['needs_routine_support']) {
            $boost += 0.04;
        }

        return $boost;
    }

    private function weekIntensityBoost(array $suggestion, array $profile, string $weekIntensity): float
    {
        if ($weekIntensity === 'light') {
            $boost = $suggestion['target_lemo'] <= $profile['recommended_target_lemo'] ? 0.1 : -0.03;

            if ($suggestion['is_habit_style']) {
                $boost += 0.05;
            }

            return $boost;
        }

        if ($weekIntensity === 'push') {
            if ($suggestion['target_lemo'] < $profile['recommended_target_lemo']) {
                return -0.02;
            }

            if ($suggestion['target_lemo'] <= $profile['recommended_target_lemo'] + 3) {
                return 0.09;
            }
        }

        return 0.0;
    }

    private function weekIntensityLoadPenalty(array $suggestion, array $profile, string $weekIntensity): float
    {
        if ($weekIntensity === 'light' && $suggestion['target_lemo'] > $profile['recommended_target_lemo']) {
            return 0.08;
        }

        if ($weekIntensity === 'push' && $suggestion['target_lemo'] <= $profile['recommended_target_lemo'] + 1) {
            return 0.0;
        }

        return 0.0;
    }

    private function runEvolution(
        Collection $kids,
        array $profiles,
        array $candidatePools,
        int $goalsPerKid,
        int $planCount,
        string $focus,
        string $weekIntensity,
        array $lockedCandidateIds,
    ): array {
        $lockedGenome = $this->resolveLockedGenome($candidatePools, $lockedCandidateIds, $goalsPerKid);
        $population = [];

        for ($i = 0; $i < self::DEFAULT_POPULATION_SIZE; $i++) {
            $population[] = $this->randomGenome($kids, $candidatePools, $goalsPerKid, $lockedGenome);
        }

        for ($generation = 0; $generation < self::DEFAULT_GENERATIONS; $generation++) {
            usort($population, fn (array $left, array $right) => $this->evaluateGenome($right, $profiles, $candidatePools, $goalsPerKid, $weekIntensity)['score']
                <=> $this->evaluateGenome($left, $profiles, $candidatePools, $goalsPerKid, $weekIntensity)['score']);

            $nextPopulation = array_slice($population, 0, self::ELITE_COUNT);

            while (count($nextPopulation) < self::DEFAULT_POPULATION_SIZE) {
                $parentA = $this->selectParent($population, $profiles, $candidatePools, $goalsPerKid, $weekIntensity);
                $parentB = $this->selectParent($population, $profiles, $candidatePools, $goalsPerKid, $weekIntensity);

                $child = $this->crossoverGenome($parentA, $parentB, $candidatePools, $goalsPerKid, $lockedGenome);
                $child = $this->mutateGenome($child, $candidatePools, $goalsPerKid, $lockedGenome);
                $nextPopulation[] = $child;
            }

            $population = $nextPopulation;
        }

        $evaluated = collect($population)
            ->map(fn (array $genome) => $this->evaluateGenome($genome, $profiles, $candidatePools, $goalsPerKid, $weekIntensity))
            ->sortByDesc('score')
            ->unique(fn (array $entry) => $entry['signature'])
            ->take($planCount)
            ->values();

        $lockedLookup = array_fill_keys($lockedCandidateIds, true);

        return $evaluated
            ->map(function (array $entry, int $index) use ($kids, $profiles, $candidatePools, $focus, $weekIntensity, $lockedLookup) {
                return $this->hydratePlan(
                    planNumber: $index + 1,
                    evaluated: $entry,
                    kids: $kids,
                    profiles: $profiles,
                    candidatePools: $candidatePools,
                    focus: $focus,
                    weekIntensity: $weekIntensity,
                    lockedLookup: $lockedLookup
                );
            })
            ->all();
    }

    private function buildBaselines(
        Collection $kids,
        array $profiles,
        array $candidatePools,
        int $goalsPerKid,
        float $bestPlanScore,
        string $weekIntensity,
        array $lockedCandidateIds,
    ): array {
        $lockedGenome = $this->resolveLockedGenome($candidatePools, $lockedCandidateIds, $goalsPerKid);
        $randomEvaluated = $this->evaluateGenome(
            $this->randomGenome($kids, $candidatePools, $goalsPerKid, $lockedGenome),
            $profiles,
            $candidatePools,
            $goalsPerKid,
            $weekIntensity
        );

        $greedyGenome = [];
        foreach ($kids as $kid) {
            $pool = $candidatePools[$kid->id] ?? [];
            $required = $lockedGenome[$kid->id] ?? [];
            $greedyGenome[$kid->id] = $this->normalizeGenomeSelections(
                array_merge($required, array_slice(array_keys($pool), 0, min($goalsPerKid, count($pool)))),
                $pool,
                min($goalsPerKid, count($pool)),
                $required
            );
        }

        $greedyEvaluated = $this->evaluateGenome($greedyGenome, $profiles, $candidatePools, $goalsPerKid, $weekIntensity);

        return [
            $this->baselineSummary('random', $randomEvaluated, $bestPlanScore),
            $this->baselineSummary('greedy', $greedyEvaluated, $bestPlanScore),
            [
                'key' => 'genetic',
                'label' => $this->plannerText(app()->getLocale(), 'baseline.genetic.label'),
                'score' => round($bestPlanScore, 1),
                'delta_to_best' => 0.0,
                'summary' => $this->plannerText(app()->getLocale(), 'baseline.genetic.summary'),
            ],
        ];
    }

    private function baselineSummary(string $type, array $evaluated, float $bestPlanScore): array
    {
        $locale = $this->sanitizeLocale(app()->getLocale());

        return [
            'key' => $type,
            'label' => $type === 'random'
                ? $this->plannerText($locale, 'baseline.random.label')
                : $this->plannerText($locale, 'baseline.greedy.label'),
            'score' => (float) $evaluated['score'],
            'delta_to_best' => round($bestPlanScore - (float) $evaluated['score'], 1),
            'summary' => $type === 'random'
                ? $this->plannerText($locale, 'baseline.random.summary')
                : $this->plannerText($locale, 'baseline.greedy.summary'),
        ];
    }

    private function randomGenome(Collection $kids, array $candidatePools, int $goalsPerKid, array $lockedGenome = []): array
    {
        $genome = [];

        foreach ($kids as $kid) {
            $poolSize = count($candidatePools[$kid->id] ?? []);
            if ($poolSize === 0) {
                $genome[$kid->id] = [];

                continue;
            }

            $targetCount = min($goalsPerKid, $poolSize);
            $selected = $this->normalizeGenomeSelections(
                $lockedGenome[$kid->id] ?? [],
                $candidatePools[$kid->id],
                $targetCount,
                $lockedGenome[$kid->id] ?? []
            );

            while (count($selected) < $targetCount) {
                $selected[] = $this->weightedPickIndex($candidatePools[$kid->id], $selected);
                $selected = array_values(array_unique($selected));
            }

            $genome[$kid->id] = $selected;
        }

        return $genome;
    }

    private function weightedPickIndex(array $pool, array $exclude): int
    {
        $weighted = [];
        $total = 0.0;

        foreach ($pool as $index => $candidate) {
            if (in_array($index, $exclude, true)) {
                continue;
            }

            $weight = max(0.01, (float) ($candidate['base_score'] ?? 0.01));
            $total += $weight;
            $weighted[] = ['index' => $index, 'threshold' => $total];
        }

        if ($weighted === []) {
            return 0;
        }

        $pick = ($this->randomFloat()) * $total;
        foreach ($weighted as $entry) {
            if ($pick <= $entry['threshold']) {
                return $entry['index'];
            }
        }

        return $weighted[array_key_last($weighted)]['index'];
    }

    private function selectParent(array $population, array $profiles, array $candidatePools, int $goalsPerKid, string $weekIntensity): array
    {
        $best = null;

        for ($i = 0; $i < 4; $i++) {
            $candidate = $population[mt_rand(0, count($population) - 1)];
            if ($best === null) {
                $best = $candidate;

                continue;
            }

            if ($this->evaluateGenome($candidate, $profiles, $candidatePools, $goalsPerKid, $weekIntensity)['score']
                > $this->evaluateGenome($best, $profiles, $candidatePools, $goalsPerKid, $weekIntensity)['score']) {
                $best = $candidate;
            }
        }

        return $best ?? $population[0];
    }

    private function crossoverGenome(array $parentA, array $parentB, array $candidatePools, int $goalsPerKid, array $lockedGenome = []): array
    {
        $child = [];

        foreach (array_keys($candidatePools) as $kidId) {
            $selected = $this->randomFloat() < 0.5
                ? ($parentA[$kidId] ?? [])
                : ($parentB[$kidId] ?? []);

            $selected = array_values(array_unique($selected));
            $poolSize = count($candidatePools[$kidId]);
            $targetCount = min($goalsPerKid, $poolSize);
            $required = $lockedGenome[$kidId] ?? [];

            while (count($selected) < $targetCount) {
                $selected[] = $this->weightedPickIndex($candidatePools[$kidId], $selected);
                $selected = array_values(array_unique($selected));
            }

            $child[$kidId] = $this->normalizeGenomeSelections($selected, $candidatePools[$kidId], $targetCount, $required);
        }

        return $child;
    }

    private function mutateGenome(array $genome, array $candidatePools, int $goalsPerKid, array $lockedGenome = []): array
    {
        foreach ($genome as $kidId => $selected) {
            $pool = $candidatePools[$kidId] ?? [];
            $required = $lockedGenome[$kidId] ?? [];

            if ($this->randomFloat() > 0.35) {
                $genome[$kidId] = $this->normalizeGenomeSelections($selected, $pool, min($goalsPerKid, count($pool)), $required);

                continue;
            }

            if (count($pool) <= count($selected)) {
                $genome[$kidId] = $this->normalizeGenomeSelections($selected, $pool, min($goalsPerKid, count($pool)), $required);

                continue;
            }

            $replaceAt = mt_rand(0, max(0, count($selected) - 1));
            $selected[$replaceAt] = $this->weightedPickIndex($pool, $selected);
            $selected = array_values(array_unique($selected));

            while (count($selected) < min($goalsPerKid, count($pool))) {
                $selected[] = $this->weightedPickIndex($pool, $selected);
                $selected = array_values(array_unique($selected));
            }

            $genome[$kidId] = $this->normalizeGenomeSelections($selected, $pool, min($goalsPerKid, count($pool)), $required);
        }

        return $genome;
    }

    private function evaluateGenome(array $genome, array $profiles, array $candidatePools, int $goalsPerKid, string $weekIntensity): array
    {
        $items = [];
        $totalsByKid = [];
        $habitCoverage = [];
        $categories = [];
        $fitAccumulator = 0.0;
        $noveltyAccumulator = 0.0;
        $duplicateTitles = [];

        foreach ($genome as $kidId => $indexes) {
            $kidItems = [];
            foreach ($indexes as $index) {
                $candidate = $candidatePools[$kidId][$index] ?? null;
                if (! $candidate) {
                    continue;
                }

                $kidItems[] = $candidate;
                $items[] = $candidate;
                $categories[] = $candidate['category_id'];
                $duplicateTitles[] = $candidate['title'];
                $fitAccumulator += (float) $candidate['base_score'];
                $noveltyAccumulator += (float) ($candidate['score_components']['novelty'] ?? 0);
            }

            $totalsByKid[$kidId] = collect($kidItems)->sum('target_lemo');
            $habitCoverage[$kidId] = collect($kidItems)->contains(fn (array $item) => $item['is_habit_style']);
        }

        $itemCount = max(1, count($items));
        $fit = $fitAccumulator / $itemCount;
        $novelty = $noveltyAccumulator / $itemCount;
        $diversity = count(array_unique($categories)) / max(1, min(count(array_unique(array_keys($profiles))) * $goalsPerKid, count($items)));
        $fairness = $this->fairnessScore($totalsByKid);
        $duplicatePenalty = 1 - (count(array_unique($duplicateTitles)) / $itemCount);

        $streakSupport = collect($profiles)
            ->map(function (array $profile, int $kidId) use ($habitCoverage) {
                if (! $profile['needs_routine_support']) {
                    return 0.75;
                }

                return ! empty($habitCoverage[$kidId]) ? 1.0 : 0.15;
            })
            ->avg() ?? 0.0;

        $overloadPenalty = collect($profiles)
            ->map(function (array $profile, int $kidId) use ($totalsByKid, $weekIntensity) {
                $plannedTarget = (int) ($totalsByKid[$kidId] ?? 0);
                if ($profile['active_goal_count'] <= 1) {
                    return 0.0;
                }

                $threshold = $this->overloadThreshold($profile, $weekIntensity);
                if ($plannedTarget <= $threshold) {
                    return 0.0;
                }

                $penalty = min(1.0, ($plannedTarget - $threshold) / max(4, $threshold));

                return $weekIntensity === 'light'
                    ? min(1.0, $penalty * 1.2)
                    : ($weekIntensity === 'push' ? $penalty * 0.8 : $penalty);
            })
            ->avg() ?? 0.0;

        $score = (
            ($fit * 0.52)
            + ($diversity * 0.14)
            + ($fairness * 0.14)
            + ($streakSupport * 0.12)
            + ($novelty * 0.08)
            - ($duplicatePenalty * 0.12)
            - ($overloadPenalty * 0.18)
        );

        return [
            'score' => round($this->clamp($score, 0.0, 1.0) * 100, 1),
            'signature' => collect($genome)
                ->map(fn (array $indexes, int $kidId) => $kidId.':'.implode(',', $indexes))
                ->implode('|'),
            'metrics' => [
                'fit' => round($fit * 100, 1),
                'diversity' => round($diversity * 100, 1),
                'fairness' => round($fairness * 100, 1),
                'streak_support' => round($streakSupport * 100, 1),
                'novelty' => round($novelty * 100, 1),
                'overload_penalty' => round($overloadPenalty * 100, 1),
            ],
            'genome' => $genome,
        ];
    }

    private function hydratePlan(
        int $planNumber,
        array $evaluated,
        Collection $kids,
        array $profiles,
        array $candidatePools,
        string $focus,
        string $weekIntensity,
        array $lockedLookup = [],
    ): array {
        $kidsData = $kids->map(function (User $kid) use ($evaluated, $profiles, $candidatePools, $lockedLookup) {
            $selectedIndexes = $evaluated['genome'][$kid->id] ?? [];
            $items = collect($selectedIndexes)
                ->map(fn (int $index) => $candidatePools[$kid->id][$index] ?? null)
                ->filter()
                ->values()
                ->map(function (array $candidate) use ($lockedLookup) {
                    return [
                        'id' => $candidate['id'],
                        'title' => $candidate['title'],
                        'description' => $candidate['description'],
                        'target_lemo' => $candidate['target_lemo'],
                        'category_label' => $candidate['category_label'],
                        'category_emoji' => $candidate['category_emoji'],
                        'fit_score' => round($candidate['base_score'] * 100, 1),
                        'reason' => $candidate['reason'],
                        'create_href' => $candidate['create_href'],
                        'locked' => isset($lockedLookup[$candidate['id']]),
                    ];
                })
                ->all();

            return [
                'id' => (int) $kid->id,
                'name' => (string) $kid->name,
                'workload' => [
                    'active_goals' => (int) $profiles[$kid->id]['active_goal_count'],
                    'pending_goals' => (int) $profiles[$kid->id]['pending_goal_count'],
                    'recommended_target_lemo' => (int) $profiles[$kid->id]['recommended_target_lemo'],
                    'current_streak' => (int) $profiles[$kid->id]['current_streak'],
                ],
                'items' => $items,
            ];
        })->values()->all();

        return [
            'id' => "plan-{$planNumber}",
            'rank' => $planNumber,
            'score' => $evaluated['score'],
            'summary' => $this->planSummary($focus, $evaluated['metrics'], $weekIntensity),
            'metrics' => $evaluated['metrics'],
            'kids' => $kidsData,
        ];
    }

    private function planSummary(string $focus, array $metrics, string $weekIntensity): string
    {
        $locale = $this->sanitizeLocale(app()->getLocale());

        if ($focus === 'recovery') {
            return $this->plannerText($locale, 'plan_summary.recovery');
        }

        if ($focus === 'challenge') {
            return $this->plannerText($locale, 'plan_summary.challenge');
        }

        if ($focus === 'streak') {
            return $this->plannerText($locale, 'plan_summary.streak');
        }

        if (($metrics['fairness'] ?? 0) >= 80 && ($metrics['diversity'] ?? 0) >= 65) {
            return $this->plannerText($locale, 'plan_summary.even');
        }

        if ($weekIntensity === 'light') {
            return $this->plannerText($locale, 'plan_summary.light');
        }

        if ($weekIntensity === 'push') {
            return $this->plannerText($locale, 'plan_summary.push');
        }

        return $this->plannerText($locale, 'plan_summary.balanced');
    }

    private function resolveLockedGenome(array $candidatePools, array $lockedCandidateIds, int $goalsPerKid): array
    {
        $lookup = [];

        foreach ($candidatePools as $kidId => $pool) {
            $poolIndexById = [];
            foreach ($pool as $index => $candidate) {
                $poolIndexById[$candidate['id']] = $index;
            }

            $required = [];
            foreach ($lockedCandidateIds as $candidateId) {
                if (isset($poolIndexById[$candidateId])) {
                    $required[] = $poolIndexById[$candidateId];
                }
            }

            $lookup[$kidId] = $this->normalizeGenomeSelections(
                $required,
                $pool,
                min($goalsPerKid, count($pool)),
                $required
            );
        }

        return $lookup;
    }

    private function normalizeGenomeSelections(array $selected, array $pool, int $targetCount, array $required = []): array
    {
        if ($targetCount <= 0 || $pool === []) {
            return [];
        }

        $selected = array_values(array_unique(array_map('intval', array_merge($required, $selected))));
        $required = array_values(array_unique(array_map('intval', $required)));

        $selected = array_values(array_filter($selected, fn (int $index) => isset($pool[$index])));
        $required = array_values(array_filter($required, fn (int $index) => isset($pool[$index])));

        if (count($required) > $targetCount) {
            usort($required, fn (int $left, int $right) => $pool[$right]['base_score'] <=> $pool[$left]['base_score']);

            return array_slice($required, 0, $targetCount);
        }

        if (count($selected) <= $targetCount) {
            return $selected;
        }

        $rest = array_values(array_diff($selected, $required));
        usort($rest, fn (int $left, int $right) => $pool[$right]['base_score'] <=> $pool[$left]['base_score']);

        return array_slice(array_merge($required, $rest), 0, $targetCount);
    }

    private function overloadThreshold(array $profile, string $weekIntensity): int
    {
        $baseThreshold = ((int) $profile['recommended_target_lemo'] * 2) + 2;

        return match ($weekIntensity) {
            'light' => max(2, $baseThreshold - 2),
            'push' => $baseThreshold + 2,
            default => $baseThreshold,
        };
    }

    private function buildWeeklySession(string $locale, string $focus, string $weekIntensity, array $profiles, int $lockedCount = 0): array
    {
        $weekStart = now()->startOfWeek();
        $weekEnd = now()->endOfWeek();
        $lowestCompletionProfile = collect($profiles)
            ->sortBy(fn (array $profile) => [$profile['completion_rate'] ?? 0, $profile['current_streak'] ?? 0])
            ->first();

        $attentionNote = $lowestCompletionProfile
            ? $this->plannerText($locale, 'session.attention_low_completion', ['name' => $lowestCompletionProfile['name']])
            : $this->plannerText($locale, 'session.attention_default');

        $rewardNote = collect($profiles)->contains(fn (array $profile) => ($profile['completed_30d'] ?? 0) >= 4)
            ? $this->plannerText($locale, 'session.reward_refresh')
            : $this->plannerText($locale, 'session.reward_keep_simple');

        return [
            'title' => $this->plannerText($locale, 'session.title'),
            'date_label' => $this->formatWeekRange($locale, $weekStart, $weekEnd),
            'start_date' => $weekStart->toDateString(),
            'end_date' => $weekEnd->toDateString(),
            'focus_summary' => match ($focus) {
                'recovery' => $this->plannerText($locale, 'session.focus_recovery'),
                'challenge' => $this->plannerText($locale, 'session.focus_challenge'),
                'streak' => $this->plannerText($locale, 'session.focus_streak'),
                default => $this->plannerText($locale, 'session.focus_balanced'),
            },
            'intensity_summary' => match ($weekIntensity) {
                'light' => $this->plannerText($locale, 'session.intensity_light'),
                'push' => $this->plannerText($locale, 'session.intensity_push'),
                default => $this->plannerText($locale, 'session.intensity_normal'),
            },
            'attention_note' => $attentionNote,
            'reward_note' => $rewardNote,
            'locked_count' => $lockedCount,
        ];
    }

    private function formatWeekRange(string $locale, mixed $weekStart, mixed $weekEnd): string
    {
        return $this->formatMonthDay($locale, $weekStart).' - '.$this->formatMonthDay($locale, $weekEnd);
    }

    private function formatMonthDay(string $locale, mixed $date): string
    {
        $months = [
            'en' => [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            'lt' => [1 => 'sau.', 'vas.', 'kov.', 'bal.', 'geg.', 'bir.', 'liep.', 'rugp.', 'rugs.', 'spal.', 'lapkr.', 'gruod.'],
            'de' => [1 => 'Jan', 'Feb', 'Maerz', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'],
        ];

        $month = $months[$locale][(int) $date->month] ?? $months['en'][(int) $date->month];

        return match ($locale) {
            'lt', 'de' => $date->day.' '.$month,
            default => $month.' '.$date->day,
        };
    }

    private function availableFocusModes(string $locale): array
    {
        return [
            ['value' => 'balanced', 'label' => $this->plannerText($locale, 'focus.balanced')],
            ['value' => 'recovery', 'label' => $this->plannerText($locale, 'focus.recovery')],
            ['value' => 'challenge', 'label' => $this->plannerText($locale, 'focus.challenge')],
            ['value' => 'streak', 'label' => $this->plannerText($locale, 'focus.streak')],
        ];
    }

    private function availableWeekIntensities(string $locale): array
    {
        return [
            [
                'value' => 'light',
                'label' => $this->plannerText($locale, 'intensity.light'),
                'description' => $this->plannerText($locale, 'intensity.light_description'),
            ],
            [
                'value' => 'normal',
                'label' => $this->plannerText($locale, 'intensity.normal'),
                'description' => $this->plannerText($locale, 'intensity.normal_description'),
            ],
            [
                'value' => 'push',
                'label' => $this->plannerText($locale, 'intensity.push'),
                'description' => $this->plannerText($locale, 'intensity.push_description'),
            ],
        ];
    }

    private function plannerText(string $locale, string $key, array $replace = []): string
    {
        $text = $this->plannerTranslations()[$locale][$key]
            ?? $this->plannerTranslations()['en'][$key]
            ?? $key;

        foreach ($replace as $replaceKey => $replaceValue) {
            $text = str_replace('{'.$replaceKey.'}', (string) $replaceValue, $text);
        }

        return $text;
    }

    private function plannerTranslations(): array
    {
        return [
            'en' => [
                'focus.balanced' => 'Balanced',
                'focus.recovery' => 'Recovery',
                'focus.challenge' => 'Challenge',
                'focus.streak' => 'Routine support',
                'intensity.light' => 'Light week',
                'intensity.normal' => 'Normal week',
                'intensity.push' => 'Push week',
                'intensity.light_description' => 'Easier wins and lower load.',
                'intensity.normal_description' => 'A steady and realistic pace.',
                'intensity.push_description' => 'A bit more challenge this week.',
                'weight.fit' => 'How well the plan matches each child right now.',
                'weight.diversity' => 'Whether the week has a healthy mix of goal types.',
                'weight.fairness' => 'Whether the load feels balanced across kids.',
                'weight.streak_support' => 'Whether the plan helps keep routines going.',
                'weight.novelty' => 'Whether the week feels fresh instead of repetitive.',
                'weight.duplicate_penalty' => 'Reduces the score when goals repeat too much.',
                'weight.overload_penalty' => 'Reduces the score when the plan looks too heavy.',
                'reason.difficulty_fit' => 'fits recent progress well',
                'reason.matches_category' => 'matches recent {category} wins',
                'reason.adds_variety' => 'adds some variety',
                'reason.supports_consistency' => 'supports consistency',
                'reason.challenge_push' => 'adds a bit more challenge',
                'reason.light_week' => 'keeps the week lighter',
                'reason.small_stretch' => 'adds a small stretch goal',
                'baseline.random.label' => 'Quick random mix',
                'baseline.random.summary' => 'A simple random plan with no optimization.',
                'baseline.greedy.label' => 'Simple top-pick plan',
                'baseline.greedy.summary' => 'Chooses the top-looking goal for each child without balancing the whole week.',
                'baseline.genetic.label' => 'AI weekly planner',
                'baseline.genetic.summary' => 'Searches for the strongest full-week mix for the whole family.',
                'plan_summary.recovery' => 'A gentler weekly mix to rebuild momentum without making the week too heavy.',
                'plan_summary.challenge' => 'A slightly more ambitious week that still stays close to what the kids can handle.',
                'plan_summary.streak' => 'A routine-friendly week that helps protect consistency.',
                'plan_summary.even' => 'A nicely balanced week with good variety across the family.',
                'plan_summary.light' => 'A lighter week focused on easier wins and low overload.',
                'plan_summary.push' => 'A more ambitious week that still stays realistic.',
                'plan_summary.balanced' => 'A balanced week built for realistic progress and variety.',
                'session.title' => 'Weekly family planning session',
                'session.attention_low_completion' => '{name} may benefit from easier wins and steadier follow-through this week.',
                'session.attention_default' => 'Use this planner to keep the week realistic for the whole family.',
                'session.reward_refresh' => 'A small reward refresh could help keep motivation high this week.',
                'session.reward_keep_simple' => 'No reward refresh needed right now. Keep the reward list simple unless motivation drops.',
                'session.focus_recovery' => 'This week favors easier wins and rebuilding momentum.',
                'session.focus_challenge' => 'This week adds a bit more stretch without ignoring recent history.',
                'session.focus_streak' => 'This week protects routines and repeatable wins.',
                'session.focus_balanced' => 'This week aims for a balanced mix of fairness, fit, and variety.',
                'session.intensity_light' => 'Family energy is set to light, so the planner prefers lower-friction goals.',
                'session.intensity_push' => 'Family energy is set to push, so the planner allows a bit more stretch.',
                'session.intensity_normal' => 'Family energy is set to normal, so the planner keeps a steady pace.',
            ],
            'lt' => [
                'focus.balanced' => 'Subalansuota',
                'focus.recovery' => 'Lengvesnė savaitė',
                'focus.challenge' => 'Daugiau iššūkio',
                'focus.streak' => 'Rutinų palaikymas',
                'intensity.light' => 'Lengva savaitė',
                'intensity.normal' => 'Įprasta savaitė',
                'intensity.push' => 'Aktyvesnė savaitė',
                'intensity.light_description' => 'Lengvesni tikslai ir mažesnis krūvis.',
                'intensity.normal_description' => 'Tolygus ir realistiškas tempas.',
                'intensity.push_description' => 'Šiek tiek daugiau iššūkio šiai savaitei.',
                'weight.fit' => 'Kiek gerai planas tinka vaikų dabartinei situacijai.',
                'weight.diversity' => 'Ar savaitėje yra pakankamai tikslų įvairovės.',
                'weight.fairness' => 'Ar krūvis tarp vaikų paskirstytas pakankamai tolygiai.',
                'weight.streak_support' => 'Ar planas padeda išlaikyti rutiną.',
                'weight.novelty' => 'Ar savaitė atrodo gaivi, o ne pasikartojanti.',
                'weight.duplicate_penalty' => 'Mažina balą, jei tikslai per daug kartojasi.',
                'weight.overload_penalty' => 'Mažina balą, jei planas atrodo per sunkus.',
                'reason.difficulty_fit' => 'gerai atitinka naujausią progresą',
                'reason.matches_category' => 'atitinka pastaruosius laimėjimus kategorijoje {category}',
                'reason.adds_variety' => 'įneša daugiau įvairovės',
                'reason.supports_consistency' => 'padeda išlaikyti pastovumą',
                'reason.challenge_push' => 'prideda šiek tiek daugiau iššūkio',
                'reason.light_week' => 'palengvina savaitę',
                'reason.small_stretch' => 'prideda nedidelį papildomą iššūkį',
                'baseline.random.label' => 'Atsitiktinis variantas',
                'baseline.random.summary' => 'Paprastas atsitiktinis planas be papildomo optimizavimo.',
                'baseline.greedy.label' => 'Paprastas pirmas pasirinkimas',
                'baseline.greedy.summary' => 'Kiekvienam vaikui parenka geriausiai atrodantį tikslą, bet nebalansuoja visos savaitės.',
                'baseline.genetic.label' => 'AI savaitės planuotojas',
                'baseline.genetic.summary' => 'Ieško stipriausio visos savaitės derinio visai šeimai.',
                'plan_summary.recovery' => 'Lengvesnis savaitės planas, padedantis atgauti pagreitį neperkraunant savaitės.',
                'plan_summary.challenge' => 'Šiek tiek ambicingesnė savaitė, bet vis dar arti to, ką vaikai gali įveikti.',
                'plan_summary.streak' => 'Rutinas palaikantis savaitės planas, padedantis išlaikyti pastovumą.',
                'plan_summary.even' => 'Tolygiai paskirstytas savaitės planas su gera įvairove visai šeimai.',
                'plan_summary.light' => 'Lengvesnė savaitė su paprastesniais laimėjimais ir mažesniu perkrovimu.',
                'plan_summary.push' => 'Aktyvesnė savaitė, kuri vis dar išlieka realistiška.',
                'plan_summary.balanced' => 'Subalansuotas savaitės planas realiam progresui ir įvairovei.',
                'session.title' => 'Savaitės planavimo sesija šeimai',
                'session.attention_low_completion' => '{name} šią savaitę gali labiau padėti lengvesni tikslai ir pastovesnis užbaigimas.',
                'session.attention_default' => 'Naudok šį planuotoją, kad savaitės planas būtų realistiškas visai šeimai.',
                'session.reward_refresh' => 'Nedidelis apdovanojimų atnaujinimas šią savaitę gali padėti išlaikyti motyvaciją.',
                'session.reward_keep_simple' => 'Kol kas apdovanojimų atnaujinti nereikia. Laikyk sąrašą paprastą, kol motyvacija nekrito.',
                'session.focus_recovery' => 'Šią savaitę labiau orientuojamasi į lengvesnius laimėjimus ir pagreičio atgavimą.',
                'session.focus_challenge' => 'Šią savaitę pridedama šiek tiek daugiau iššūkio, bet neignoruojama paskutinė istorija.',
                'session.focus_streak' => 'Šią savaitę saugomos rutinos ir pasikartojantys laimėjimai.',
                'session.focus_balanced' => 'Šią savaitę siekiama balanso tarp tinkamumo, teisingumo ir įvairovės.',
                'session.intensity_light' => 'Šeimos energija nustatyta kaip lengva, todėl planuotojas labiau renkasi mažesnio pasipriešinimo tikslus.',
                'session.intensity_push' => 'Šeimos energija nustatyta kaip aktyvesnė, todėl planuotojas leidžia šiek tiek daugiau iššūkio.',
                'session.intensity_normal' => 'Šeimos energija nustatyta kaip įprasta, todėl planuotojas laiko stabilų tempą.',
            ],
            'de' => [
                'focus.balanced' => 'Ausgewogen',
                'focus.recovery' => 'Leichtere Woche',
                'focus.challenge' => 'Mehr Herausforderung',
                'focus.streak' => 'Routinen staerken',
                'intensity.light' => 'Leichte Woche',
                'intensity.normal' => 'Normale Woche',
                'intensity.push' => 'Aktivere Woche',
                'intensity.light_description' => 'Einfachere Ziele und weniger Belastung.',
                'intensity.normal_description' => 'Ein ruhiges und realistisches Tempo.',
                'intensity.push_description' => 'Diese Woche etwas mehr Herausforderung.',
                'weight.fit' => 'Wie gut der Plan zur aktuellen Situation der Kinder passt.',
                'weight.diversity' => 'Ob die Woche genug Abwechslung bei den Zielen hat.',
                'weight.fairness' => 'Ob die Belastung fair auf die Kinder verteilt ist.',
                'weight.streak_support' => 'Ob der Plan hilft, Routinen aufrechtzuerhalten.',
                'weight.novelty' => 'Ob sich die Woche frisch statt wiederholt anfuehlt.',
                'weight.duplicate_penalty' => 'Zieht Punkte ab, wenn sich Ziele zu stark wiederholen.',
                'weight.overload_penalty' => 'Zieht Punkte ab, wenn der Plan zu schwer wirkt.',
                'reason.difficulty_fit' => 'passt gut zum juengsten Fortschritt',
                'reason.matches_category' => 'passt zu juengsten Erfolgen in {category}',
                'reason.adds_variety' => 'bringt mehr Abwechslung hinein',
                'reason.supports_consistency' => 'unterstuetzt Konstanz',
                'reason.challenge_push' => 'bringt etwas mehr Herausforderung',
                'reason.light_week' => 'haelt die Woche leichter',
                'reason.small_stretch' => 'bringt ein kleines Stretch-Ziel hinein',
                'baseline.random.label' => 'Zufaellige Mischung',
                'baseline.random.summary' => 'Ein einfacher Zufallsplan ohne weitere Optimierung.',
                'baseline.greedy.label' => 'Einfacher Top-Tipp',
                'baseline.greedy.summary' => 'Waehlt fuer jedes Kind das beste Einzelziel, balanciert aber nicht die ganze Woche.',
                'baseline.genetic.label' => 'KI-Wochenplaner',
                'baseline.genetic.summary' => 'Sucht die staerkste Wochenmischung fuer die ganze Familie.',
                'plan_summary.recovery' => 'Eine leichtere Woche, um wieder Schwung aufzubauen, ohne zu ueberladen.',
                'plan_summary.challenge' => 'Eine etwas ambitioniertere Woche, die trotzdem realistisch bleibt.',
                'plan_summary.streak' => 'Eine routinenfreundliche Woche, die Konstanz schuetzt.',
                'plan_summary.even' => 'Eine gut ausbalancierte Woche mit gesunder Abwechslung fuer die Familie.',
                'plan_summary.light' => 'Eine leichtere Woche mit einfachen Erfolgen und wenig Ueberlastung.',
                'plan_summary.push' => 'Eine aktivere Woche, die trotzdem realistisch bleibt.',
                'plan_summary.balanced' => 'Eine ausgewogene Woche fuer realistischen Fortschritt und Abwechslung.',
                'session.title' => 'Woechentliche Familienplanung',
                'session.attention_low_completion' => '{name} koennte diese Woche von einfacheren Erfolgen und mehr Konstanz profitieren.',
                'session.attention_default' => 'Nutze diesen Planer, damit die Woche fuer die ganze Familie realistisch bleibt.',
                'session.reward_refresh' => 'Ein kleines Reward-Update koennte diese Woche die Motivation hochhalten.',
                'session.reward_keep_simple' => 'Im Moment ist kein Reward-Update noetig. Halte die Liste einfach, solange die Motivation stabil bleibt.',
                'session.focus_recovery' => 'Diese Woche setzt eher auf einfachere Erfolge und neuen Schwung.',
                'session.focus_challenge' => 'Diese Woche bringt etwas mehr Herausforderung hinein, ohne die juengste Entwicklung zu ignorieren.',
                'session.focus_streak' => 'Diese Woche schuetzt Routinen und wiederholbare Erfolge.',
                'session.focus_balanced' => 'Diese Woche sucht eine gute Mischung aus Passung, Fairness und Abwechslung.',
                'session.intensity_light' => 'Die Familienenergie steht auf leicht, daher bevorzugt der Planer reibungsaermere Ziele.',
                'session.intensity_push' => 'Die Familienenergie steht auf aktiver, daher erlaubt der Planer etwas mehr Herausforderung.',
                'session.intensity_normal' => 'Die Familienenergie steht auf normal, daher haelt der Planer ein stabiles Tempo.',
            ],
        ];
    }

    private function fairnessScore(array $totalsByKid): float
    {
        if ($totalsByKid === []) {
            return 0.0;
        }

        $values = array_values($totalsByKid);
        $average = array_sum($values) / max(1, count($values));
        if ($average <= 0) {
            return 1.0;
        }

        $variance = array_sum(array_map(
            fn (float|int $value) => ($value - $average) ** 2,
            $values
        )) / max(1, count($values));

        $deviation = sqrt($variance);

        return $this->clamp(1 - ($deviation / max(1, $average)), 0.0, 1.0);
    }

    private function tokenize(string $value): array
    {
        $normalized = $this->normalize($value);
        if ($normalized === '') {
            return [];
        }

        return collect(preg_split('/\s+/', $normalized) ?: [])
            ->filter(fn (string $token) => Str::length($token) >= 3 || ctype_digit($token))
            ->values()
            ->all();
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower($value);
        $value = str_replace(
            ['ą', 'č', 'ę', 'ė', 'į', 'š', 'ų', 'ū', 'ž', 'ä', 'ö', 'ü', 'ß'],
            ['a', 'c', 'e', 'e', 'i', 's', 'u', 'u', 'z', 'a', 'o', 'u', 'ss'],
            $value
        );

        $value = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }

    private function jaccard(array $left, array $right): float
    {
        $left = array_values(array_unique($left));
        $right = array_values(array_unique($right));

        if ($left === [] || $right === []) {
            return 0.0;
        }

        $intersection = count(array_intersect($left, $right));
        $union = count(array_unique(array_merge($left, $right)));

        return $union > 0 ? $intersection / $union : 0.0;
    }

    private function isHabitStyle(array $tokens): bool
    {
        $habitSignals = [
            'every', 'daily', 'routine', 'morning', 'evening', 'week', 'days',
            'straight', 'before', 'bed', 'night', 'time', 'brush', 'read',
        ];

        return count(array_intersect($tokens, $habitSignals)) >= 2;
    }

    private function clamp(float|int $value, float|int $min, float|int $max): float|int
    {
        return max($min, min($max, $value));
    }

    private function randomFloat(): float
    {
        return mt_rand(0, mt_getrandmax()) / mt_getrandmax();
    }
}
