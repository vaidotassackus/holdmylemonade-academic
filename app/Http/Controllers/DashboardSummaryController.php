<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ApiLocale;
use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\AwardSavingGoal;
use App\Models\AwardSuggestion;
use App\Models\Goal;
use App\Models\User;
use App\Services\DashboardCache;
use App\Services\DashboardProductMomentService;
use App\Services\FamilyMilestoneService;
use App\Services\NextBestActionService;
use App\Services\RewardProgressService;
use App\Services\StarterPackService;
use App\Services\WalletService;
use App\Services\WeeklyGoalRankingService;
use App\Services\WeeklyInsightService;
use App\Support\AppReviewPrompt;
use App\Support\AvatarManager;
use App\Support\AwardSavingGoalPresenter;
use App\Support\WebTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardSummaryController extends Controller
{
    private const TODAY_GOALS_LIMIT = 8;

    private const PREMIUM_UPSELL_MIN_DAYS = 14;

    private const PREMIUM_UPSELL_MIN_ACTIVE_DAYS = 4;

    private const PREMIUM_UPSELL_MIN_COMPLETED_GOALS = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $summary = $this->withCardTexts($this->summaryFor($request));
        $summary['family_start'] = $this->familyStartFor($request->user());
        // The native apps ask for a rating with the system's own sheet;
        // the old app's pages get the same answer as a shared prop.
        $summary['app_review_prompt'] = $this->isNativeApp($request)
            && $request->user() !== null
            && AppReviewPrompt::dueFor($request->user());

        return response()->json($summary);
    }

    /**
     * The first steps of a new parent (a kid, a goal, a reward) for the
     * native app's Today card. Never cached: it changes with every step.
     *
     * The web's onboarding counts what this adult created. Here the family
     * counts: an adult invited into a family that already runs, or a parent
     * whose goals all came from the kids' suggestions, has nothing to set
     * up.
     *
     * @return array<string, mixed>|null
     */
    private function isNativeApp(Request $request): bool
    {
        return str_starts_with((string) $request->header(ApiLocale::CLIENT_HEADER), ApiLocale::NATIVE_CLIENT_PREFIX);
    }

    private function familyStartFor(?User $user): ?array
    {
        if (! $user || ! $user->needsOnboarding() || ! $user->family_id) {
            return null;
        }

        $familyId = (int) $user->family_id;
        $start = fn (string $step, int $completed, ?string $childName = null) => [
            'step' => $step,
            'completed' => $completed,
            'total' => 3,
            'child_name' => $childName,
        ];

        $child = User::query()
            ->where('family_id', $familyId)
            ->where('role', 'kid')
            ->latest('id')
            ->first(['id', 'name']);
        if (! $child) {
            return $start('child', 0);
        }

        $goal = Goal::query()
            ->where('family_id', $familyId)
            ->latest('id')
            ->first(['id', 'child_id']);
        if (! $goal) {
            return $start('goal', 1, $child->name);
        }

        if (! Award::query()->where('family_id', $familyId)->exists()) {
            $goalChildName = User::query()
                ->whereKey($goal->child_id)
                ->where('family_id', $familyId)
                ->value('name') ?: $child->name;

            return $start('award', 2, $goalChildName);
        }

        return null;
    }

    /**
     * Adds ready sentences to the two parent cards (the weekly insight and
     * the next best action) for the native app. The web builds the same
     * texts in Dashboard.vue and ignores the extra `text` key. Added after
     * the cache, so the language is the request's.
     *
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function withCardTexts(array $summary): array
    {
        if (is_array($summary['weekly_insight'] ?? null)) {
            $summary['weekly_insight']['text'] = $this->weeklyInsightText($summary['weekly_insight']);
        }
        if (is_array($summary['next_best_action'] ?? null)) {
            $summary['next_best_action']['text'] = $this->nextBestActionText($summary['next_best_action']);
        }

        return $summary;
    }

    /**
     * @param  array<string, mixed>  $insight
     * @return array<string, string>|null
     */
    private function weeklyInsightText(array $insight): ?array
    {
        $goals = (int) ($insight['goals_completed'] ?? 0);

        [$status, $name, $params] = match ($insight['type'] ?? null) {
            'approval_bottleneck' => ['attention', 'approvalBottleneck', ['count' => (int) ($insight['pending_total'] ?? 0)]],
            'reward_gap' => ['rewardGap', 'rewardGap', ['goals' => $goals, 'rewards' => (int) ($insight['rewards_redeemed'] ?? 0)]],
            'low_momentum' => ['reset', 'lowMomentum', []],
            'first_win_ready' => ['momentum', 'firstWinReady', ['goals' => $goals]],
            default => [null, null, []],
        };
        if ($name === null) {
            return null;
        }

        return [
            'status' => WebTranslations::text("dashboard.weeklyInsight.status.{$status}"),
            'title' => WebTranslations::text("dashboard.weeklyInsight.{$name}Title"),
            'body' => WebTranslations::text("dashboard.weeklyInsight.{$name}Body", $params),
            'cta' => WebTranslations::text('dashboard.weeklyInsight.cta.'.($insight['cta_type'] ?? 'create_easy_goal')),
        ];
    }

    /**
     * @param  array<string, mixed>  $action
     * @return array<string, string>|null
     */
    private function nextBestActionText(array $action): ?array
    {
        [$status, $name, $whyReason] = match ($action['type'] ?? null) {
            'create_easy_goal' => ['firstWinReached', 'createEasyGoal', 'low_active_goals_after_first_win'],
            'create_small_reward' => ['momentumBuilding', 'createSmallReward', 'low_reward_variety_after_first_win'],
            default => [null, null, null],
        };
        if ($name === null) {
            return null;
        }

        $body = ($action['reason'] ?? null) === $whyReason ? 'Why' : 'Body';

        return [
            'status' => WebTranslations::text("dashboard.nextAction.status.{$status}"),
            'title' => WebTranslations::text('dashboard.nextAction.title'),
            'body' => WebTranslations::text("dashboard.nextAction.{$name}{$body}"),
            'cta' => WebTranslations::text("dashboard.nextAction.{$name}Cta"),
        ];
    }

    public function summaryFor(Request $request): array
    {
        $user = $request->user();
        if (! $user || ! $user->family_id) {
            return $this->emptySummary();
        }

        $cacheTtlSeconds = max(0, (int) config('performance.dashboard_summary_cache_seconds', 60));
        if ($request->boolean('fresh')) {
            // A change committed during the build must invalidate this result too.
            $cacheKey = $cacheTtlSeconds > 0 ? $this->cacheKeyFor($user) : null;
            $summary = $this->buildSummary($user);
            if ($cacheTtlSeconds > 0) {
                app(DashboardCache::class)->store()->put(
                    $cacheKey,
                    $summary,
                    now()->addSeconds($cacheTtlSeconds),
                );
            }

            return $summary;
        }

        if ($cacheTtlSeconds <= 0) {
            return $this->buildSummary($user);
        }

        $cacheKey = $this->cacheKeyFor($user);
        $summary = app(DashboardCache::class)->store()->remember(
            $cacheKey,
            now()->addSeconds($cacheTtlSeconds),
            fn () => $this->buildSummary($user)
        );

        return $summary;
    }

    private function buildSummary(User $user): array
    {
        $familyId = (int) $user->family_id;
        $weekAgo = now()->subDays(7);
        $goalsQuery = Goal::query()
            ->where('family_id', $familyId)
            ->where('status', '!=', 'archived');

        if ($user->role === 'kid') {
            $goalsQuery->where('child_id', $user->id);
        }

        $counts = (clone $goalsQuery)->selectRaw(
            "MAX(updated_at) AS latest_update_at,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_total,
            SUM(CASE WHEN status = 'completed' AND completed_at >= ? THEN 1 ELSE 0 END) AS done_today,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS open,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS created_this_week,
            SUM(CASE WHEN completed_at >= ? THEN 1 ELSE 0 END) AS done_this_week",
            [now()->startOfDay(), $weekAgo, $weekAgo],
        )->first();
        $goals = [];
        foreach (['completed_total', 'done_today', 'open', 'pending', 'created_this_week', 'done_this_week'] as $field) {
            $goals[$field] = (int) $counts->{$field};
        }
        $goals['latest_update_at'] = $counts->latest_update_at
            ? Carbon::parse($counts->latest_update_at)->toISOString() : null;
        $completedGoalsTotal = $goals['completed_total'];
        $completedGoalsToday = $goals['done_today'];
        $hasCompletedGoalMilestone = app(FamilyMilestoneService::class)->hasCompletedGoal($familyId);

        $todayGoals = $this->todayGoalsFor($goalsQuery);

        $awards = [
            'approved_count' => 0,
            'pending_redemptions' => 0,
            'pending_suggestions' => 0,
            'redeemed_count' => 0,
            'latest_update_at' => null,
        ];

        if ($user->role === 'parent') {
            $awardCounts = Award::query()->where('family_id', $familyId)->whereNull('consumed_at')
                ->selectRaw('COUNT(*) AS total, MAX(updated_at) AS latest_update_at')->first();
            $redemptionCounts = AwardRedemption::query()->where('family_id', $familyId)->selectRaw(
                "SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status IN ('approved', 'delivered') THEN 1 ELSE 0 END) AS redeemed,
                MAX(updated_at) AS latest_update_at",
            )->first();
            $suggestionCounts = AwardSuggestion::query()->where('family_id', $familyId)->where('status', 'pending')
                ->selectRaw('COUNT(*) AS total, MAX(updated_at) AS latest_update_at')->first();
            $awards = [
                'approved_count' => (int) $awardCounts->total,
                'pending_redemptions' => (int) $redemptionCounts->pending,
                'pending_suggestions' => (int) $suggestionCounts->total,
                'redeemed_count' => (int) $redemptionCounts->redeemed,
                'latest_update_at' => $this->latestIsoTimestamp([
                    $awardCounts->latest_update_at, $redemptionCounts->latest_update_at, $suggestionCounts->latest_update_at,
                ]),
            ];
        }
        $pending = $this->pendingPreviewsFor($user);

        $savingGoal = null;
        $globalWeeklyRank = null;
        if ($user->role === 'kid') {
            $goal = AwardSavingGoal::query()
                ->with('award')
                ->where('family_id', $familyId)
                ->where('child_id', $user->id)
                ->first();

            $savingGoal = AwardSavingGoalPresenter::fromGoal(
                $goal,
                (int) app(WalletService::class)->getBalance((int) $user->id),
            );

            $globalWeeklyRank = app(WeeklyGoalRankingService::class)->currentForKid($user);
        }

        $rewardProgresses = $this->rewardProgressesFor($user);
        $rewardProgress = $this->closestRewardProgress($rewardProgresses);
        $productMoment = app(DashboardProductMomentService::class)->forUser($user, $rewardProgresses);

        $starterPacks = [];
        if ($user->role === 'parent' && app(StarterPackService::class)->shouldShowForEarlyFamily($user, [
            'goals_active' => $goals['open'],
            'goals_pending' => $goals['pending'],
            'awards_active' => $awards['approved_count'],
            'pending_redemptions' => $awards['pending_redemptions'],
            'pending_suggestions' => $awards['pending_suggestions'],
        ])) {
            $starterPacks = app(StarterPackService::class)->catalogFor($user);
        }

        $weeklyInsightAction = app(NextBestActionService::class)->forUser(
            $user,
            [
                'include_pending_actions' => true,
                'pending_source' => 'dashboard',
                'goal_source' => 'dashboard_retention',
                'reward_source' => 'dashboard_retention',
                'kid_reward_source' => 'dashboard_first_reward',
            ],
        );

        $hasBlockingPendingAction = is_array($weeklyInsightAction)
            && str_starts_with((string) ($weeklyInsightAction['type'] ?? ''), 'review_pending_');

        $dashboardNextBestAction = $hasBlockingPendingAction ? null : $weeklyInsightAction;

        $weeklyInsightVisibleUntil = now()->startOfWeek()->addHours(48);
        $shouldShowWeeklyInsight = now()->lte($weeklyInsightVisibleUntil);

        $rewardsRedeemedThisWeek = 0;
        if ($user->role === 'parent') {
            $rewardsRedeemedThisWeek = AwardRedemption::query()
                ->where('family_id', $familyId)
                ->where('created_at', '>=', $weekAgo)
                ->count();
        } elseif ($user->role === 'kid') {
            $rewardsRedeemedThisWeek = AwardRedemption::query()
                ->where('family_id', $familyId)
                ->where('child_id', (int) $user->id)
                ->where('created_at', '>=', $weekAgo)
                ->count();
        }

        $premiumUpsell = $this->premiumUpsellFor($user, $goalsQuery, $completedGoalsTotal);

        return [
            'goals' => $goals,
            'pending_previews' => $pending,
            'awards' => $awards,
            'saving_goal' => $savingGoal,
            'global_weekly_rank' => $globalWeeklyRank,
            'starter_packs' => $starterPacks,
            'next_best_action' => $dashboardNextBestAction,
            'weekly_insight' => $shouldShowWeeklyInsight
                ? app(WeeklyInsightService::class)->forUser(
                    $user,
                    [
                        'next_best_action' => $weeklyInsightAction,
                        'goals_completed' => $goals['done_this_week'],
                        'goals_created' => $goals['created_this_week'],
                        'rewards_redeemed' => $rewardsRedeemedThisWeek,
                        'pending_goals' => $goals['pending'],
                        'pending_redemptions' => $awards['pending_redemptions'],
                        'pending_suggestions' => $awards['pending_suggestions'],
                    ],
                )
                : null,
            'premium_upsell' => $premiumUpsell,
            'product_moment' => $productMoment,
            'today' => [
                'active_count' => $goals['open'],
                'completed_today' => $completedGoalsToday,
                'completed_total' => $completedGoalsTotal,
                'goals' => $todayGoals,
                'reward_progress' => $rewardProgress,
                'reward_progresses' => $rewardProgresses,
                'first_win_ready' => ! $hasCompletedGoalMilestone
                    && $goals['open'] > 0
                    && $rewardProgress !== null,
            ],
        ];
    }

    private function emptySummary(): array
    {
        return [
            'goals' => [
                'open' => 0,
                'pending' => 0,
                'created_this_week' => 0,
                'done_this_week' => 0,
                'done_today' => 0,
                'completed_total' => 0,
                'latest_update_at' => null,
            ],
            'awards' => [
                'approved_count' => 0,
                'pending_redemptions' => 0,
                'pending_suggestions' => 0,
                'redeemed_count' => 0,
                'latest_update_at' => null,
            ],
            'saving_goal' => null,
            'global_weekly_rank' => null,
            'starter_packs' => [],
            'next_best_action' => null,
            'weekly_insight' => null,
            'premium_upsell' => [
                'eligible' => false,
                'active_days_last_14' => 0,
                'completed_goals_total' => 0,
            ],
            'product_moment' => null,
            'today' => [
                'active_count' => 0,
                'completed_today' => 0,
                'completed_total' => 0,
                'goals' => [],
                'reward_progress' => null,
                'reward_progresses' => [],
                'first_win_ready' => false,
            ],
        ];
    }

    private function premiumUpsellFor(User $user, Builder $goalsQuery, int $completedGoalsTotal): array
    {
        if (
            $user->role !== 'parent'
            || $user->family()->whereNotNull('dashboard_premium_offer_shown_at')->exists()
            || $completedGoalsTotal < self::PREMIUM_UPSELL_MIN_COMPLETED_GOALS
        ) {
            return [
                'eligible' => false,
                'active_days_last_14' => 0,
                'completed_goals_total' => $completedGoalsTotal,
            ];
        }

        $firstCompletedAt = (clone $goalsQuery)
            ->where('status', Goal::STATUS_COMPLETED)
            ->whereNotNull('completed_at')
            ->min('completed_at');

        if (! $firstCompletedAt) {
            return [
                'eligible' => false,
                'active_days_last_14' => 0,
                'completed_goals_total' => $completedGoalsTotal,
            ];
        }

        $timezone = $user->preferredTimezone();
        $now = Carbon::now($timezone);
        $windowStart = $now->copy()->subDays(13)->startOfDay();
        $windowEnd = $now->copy()->endOfDay();
        $activeDays = (clone $goalsQuery)
            ->where('status', Goal::STATUS_COMPLETED)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$windowStart->copy()->utc(), $windowEnd->copy()->utc()])
            ->get(['completed_at'])
            ->map(fn (Goal $goal) => $goal->completed_at->copy()->timezone($timezone)->toDateString())
            ->unique()
            ->count();

        $firstCompletion = Carbon::parse((string) $firstCompletedAt, 'UTC')->timezone($timezone);
        $hasUsedForTwoWeeks = $firstCompletion->lte($now->copy()->subDays(self::PREMIUM_UPSELL_MIN_DAYS));

        return [
            'eligible' => $hasUsedForTwoWeeks && $activeDays >= self::PREMIUM_UPSELL_MIN_ACTIVE_DAYS,
            'active_days_last_14' => $activeDays,
            'completed_goals_total' => $completedGoalsTotal,
        ];
    }

    private function todayGoalsFor(Builder $goalsQuery): array
    {
        $rankedGoals = (clone $goalsQuery)
            ->where('status', Goal::STATUS_ACTIVE)
            ->select([
                'goals.id',
                'goals.child_id',
                'goals.deadline_at',
                'goals.created_at',
            ])
            ->selectRaw(
                'ROW_NUMBER() OVER (
                    PARTITION BY child_id
                    ORDER BY
                        CASE WHEN deadline_at IS NULL THEN 1 ELSE 0 END,
                        deadline_at,
                        created_at,
                        id
                ) AS child_position'
            );

        $goalIds = DB::query()
            ->fromSub($rankedGoals, 'ranked_today_goals')
            ->orderBy('child_position')
            ->orderByRaw('CASE WHEN deadline_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('deadline_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::TODAY_GOALS_LIMIT)
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        if ($goalIds->isEmpty()) {
            return [];
        }

        $goalsById = Goal::query()
            ->with('child:id,name,avatar_path')
            ->whereIn('id', $goalIds)
            ->get([
                'id',
                'child_id',
                'title',
                'target_lemo',
                'progress_lemo',
                'deadline_at',
            ])
            ->keyBy('id');

        return $goalIds
            ->map(fn (int $goalId) => $goalsById->get($goalId))
            ->filter()
            ->map(fn (Goal $goal) => [
                'id' => (int) $goal->id,
                'child_id' => (int) $goal->child_id,
                'title' => $goal->title,
                'child_name' => $goal->child?->name,
                'child_avatar_url' => AvatarManager::url($goal->child?->avatar_path),
                'target_lemo' => (int) $goal->target_lemo,
                'progress_lemo' => (int) $goal->progress_lemo,
                'deadline_at' => $goal->deadline_at?->toDateString(),
                'is_overdue' => $goal->deadline_at?->isBefore(today()) ?? false,
                'is_due_today' => $goal->deadline_at?->isToday() ?? false,
            ])
            ->values()
            ->all();
    }

    private function rewardProgressesFor(User $user): array
    {
        return app(RewardProgressService::class)->forUser($user);
    }

    private function closestRewardProgress(array $progresses): ?array
    {
        if ($progresses === []) {
            return null;
        }

        usort($progresses, function (array $left, array $right): int {
            $remainingComparison = $left['remaining_lemo'] <=> $right['remaining_lemo'];
            if ($remainingComparison !== 0) {
                return $remainingComparison;
            }

            $progressComparison = $right['progress'] <=> $left['progress'];
            if ($progressComparison !== 0) {
                return $progressComparison;
            }

            return strcmp((string) $left['child_name'], (string) $right['child_name']);
        });

        return $progresses[0];
    }

    private function pendingPreviewsFor(User $user): array
    {
        $previews = ['goals' => [], 'awards' => []];
        if ($user->role !== 'parent') {
            return $previews;
        }
        $previews['goals'] = Goal::query()->where('family_id', $user->family_id)->where('status', 'pending')
            ->with('child:id,name')->orderBy('id')->limit(8)->get(['id', 'child_id', 'title', 'target_lemo'])
            ->map(fn ($goal) => [
                'id' => $goal->id, 'title' => $goal->title, 'child_name' => $goal->child?->name,
                'target_lemo' => (int) $goal->target_lemo,
            ])->all();
        $suggestions = AwardSuggestion::query()->where('family_id', $user->family_id)->where('status', 'pending')
            ->with('child:id,name')->orderBy('id')->limit(8)->get(['id', 'child_id', 'title', 'price_lemo'])
            ->map(fn ($item) => [
                'id' => $item->id, 'title' => $item->title, 'child_name' => $item->child?->name,
                'price_lemo' => (int) $item->price_lemo, 'kind' => 'suggestion',
            ]);
        $redemptions = AwardRedemption::query()->where('family_id', $user->family_id)->where('status', 'pending')
            ->with(['child:id,name', 'award:id,title,price_lemo'])->orderBy('id')->limit(8)->get()
            ->map(fn ($item) => [
                'id' => $item->id, 'title' => $item->award?->title ?? $item->award_title,
                'child_name' => $item->child?->name,
                'price_lemo' => (int) ($item->award?->price_lemo ?? $item->award_price_lemo), 'kind' => 'redemption',
            ]);
        $previews['awards'] = $suggestions->concat($redemptions)->take(8)->values()->all();

        return $previews;
    }

    private function cacheKeyFor(User $user): string
    {
        return app(DashboardCache::class)->keyFor($user);
    }

    private function latestIsoTimestamp(array $timestamps): ?string
    {
        $latest = null;
        foreach ($timestamps as $value) {
            if (! $value) {
                continue;
            }

            $candidate = (string) $value;
            if ($latest === null || $candidate > $latest) {
                $latest = $candidate;
            }
        }

        if ($latest === null) {
            return null;
        }

        return Carbon::parse($latest)->toISOString();
    }
}
