<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserInsightState;
use App\Services\StreakService;
use App\Support\WebTranslations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InsightsPageController extends Controller
{
    public function __construct(private StreakService $streakService) {}

    public function index(Request $request)
    {
        return inertia('Insights/Index', $this->props($request));
    }

    /**
     * GET /api/v1/insights: the same numbers for the native app. Nudges
     * come as ready sentences in the request's language (the web renders
     * them from its own i18n files), each with its one-tap action, without
     * the ones the parent dismissed or acted on.
     */
    public function json(Request $request): JsonResponse
    {
        $props = $this->props($request);
        $insights = $props['insights'];
        $hidden = array_keys($props['insightStateMap'] ?? []);

        $nudges = collect($insights['nudges'])
            ->reject(fn (array $nudge) => isset($nudge['id']) && in_array($nudge['id'], $hidden, true))
            ->map(fn (array $nudge) => [
                'id' => (string) ($nudge['id'] ?? $nudge['key']),
                'type' => (string) ($nudge['type'] ?? 'info'),
                'text' => $this->nudgeText((string) $nudge['key'], $nudge['params'] ?? []),
                'action' => $this->nativeAction($nudge['primary_action'] ?? null),
            ])
            ->filter(fn (array $nudge) => $nudge['text'] !== '')
            ->values();

        return response()->json([
            'is_premium' => (bool) $props['isPremium'],
            'summary' => $insights['summary'],
            'kids' => $insights['kids'],
            'trend' => $insights['trend'],
            'stagnant_goals' => $insights['stagnant_goals'],
            'nudges' => $nudges,
        ]);
    }

    /**
     * A nudge's one-tap action as a draft the app can open in its own
     * sheet. The web carries the same values in the action link's query.
     *
     * @param  array<string, mixed>|null  $action
     * @return array<string, mixed>|null
     */
    private function nativeAction(?array $action): ?array
    {
        if (! $action || empty($action['type'])) {
            return null;
        }

        parse_str((string) parse_url((string) ($action['href'] ?? ''), PHP_URL_QUERY), $query);

        return [
            'type' => (string) $action['type'],
            'child_id' => isset($query['child_id']) ? (int) $query['child_id'] : null,
            'title' => isset($query['title']) ? (string) $query['title'] : null,
            'description' => isset($query['description']) ? (string) $query['description'] : null,
            'target_lemo' => isset($query['target_lemo']) ? (int) $query['target_lemo'] : null,
            'recommended_cost' => isset($query['recommended_cost']) ? (int) $query['recommended_cost'] : null,
        ];
    }

    /**
     * A nudge sentence from the web's i18n file, with its {params} filled in.
     *
     * @param  array<string, mixed>  $params
     */
    private function nudgeText(string $key, array $params): string
    {
        return WebTranslations::text($key, $params);
    }

    /**
     * @return array<string, mixed>
     */
    private function props(Request $request): array
    {
        abort_unless($request->user()?->role === 'parent', 403);

        $familyId = $request->user()->family_id;
        $family = $familyId ? Family::find($familyId) : null;
        $isPremium = $family ? $family->hasActivePremium() : false;

        if (! $isPremium || ! $familyId) {
            return [
                'isPremium' => false,
                'insightStateMap' => [],
                'insights' => [
                    'summary' => [
                        'goals_total' => 0,
                        'goals_completed' => 0,
                        'completion_rate' => 0,
                        'avg_completion_days' => 0,
                        'lemo_earned' => 0,
                        'lemo_redeemed' => 0,
                        'reward_balance' => 0,
                        'reward_redemption_rate' => 0,
                        'recommended_reward_cost' => 10,
                        'completed_7d' => 0,
                        'previous_completed_7d' => 0,
                        'completed_7d_delta' => 0,
                        'completed_7d_delta_percent' => null,
                        'completed_30d' => 0,
                        'redemptions_30d' => 0,
                        'stagnant_goals_count' => 0,
                        'oldest_stagnant_goal_days' => 0,
                    ],
                    'kids' => [],
                    'trend' => [],
                    'trend_children' => [],
                    'stagnant_goals' => [],
                    'nudges' => [
                        ['key' => 'insights.nudges.noData', 'params' => []],
                    ],
                ],
            ];
        }

        $now = Carbon::now();
        $since7 = $now->copy()->subDays(7);
        $previousSince7 = $now->copy()->subDays(14);
        $since30 = $now->copy()->subDays(30);
        $stagnantSince = $now->copy()->subDays(5);
        $durationSql = match (DB::connection()->getDriverName()) {
            'sqlite' => '(julianday(completed_at) - julianday(created_at))',
            'pgsql' => 'EXTRACT(EPOCH FROM (completed_at - created_at)) / 86400.0',
            default => 'TIMESTAMPDIFF(SECOND, created_at, completed_at) / 86400.0',
        };
        $childCounts = Goal::forFamily($familyId)->select('child_id')->selectRaw(
            "COUNT(*) AS total,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN status IN ('active', 'pending') THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN status = 'completed' THEN target_lemo ELSE 0 END) AS earned,
            SUM(CASE WHEN status = 'completed' AND completed_at IS NOT NULL THEN {$durationSql} ELSE 0 END) AS duration_days,
            SUM(CASE WHEN status = 'completed' AND completed_at IS NOT NULL THEN 1 ELSE 0 END) AS duration_count,
            SUM(CASE WHEN status = 'completed' AND completed_at >= ? THEN 1 ELSE 0 END) AS completed_7d,
            SUM(CASE WHEN status = 'completed' AND completed_at >= ? AND completed_at < ? THEN 1 ELSE 0 END) AS previous_7d,
            SUM(CASE WHEN status = 'completed' AND completed_at >= ? THEN 1 ELSE 0 END) AS completed_30d,
            SUM(CASE WHEN completed_at >= ? THEN 1 ELSE 0 END) AS child_completed_30d,
            SUM(CASE WHEN status IN ('active', 'pending') AND created_at <= ? THEN 1 ELSE 0 END) AS stagnant",
            [$since7, $previousSince7, $since7, $since30, $since30, $stagnantSince],
        )->groupBy('child_id')->get()->keyBy('child_id');
        $goalsTotal = (int) $childCounts->sum('total');
        $goalsCompleted = (int) $childCounts->sum('completed');
        $completionRate = $goalsTotal > 0 ? (int) round($goalsCompleted / $goalsTotal * 100) : 0;
        $durationCount = (int) $childCounts->sum('duration_count');
        $avgCompletionDays = $durationCount > 0 ? (int) round($childCounts->sum('duration_days') / $durationCount) : 0;
        $lemoEarned = (int) $childCounts->sum('earned');
        $redemptionTotals = AwardRedemption::query()
            ->leftJoin('awards', 'awards.id', '=', 'award_redemptions.award_id')
            ->where('award_redemptions.family_id', $familyId)
            ->whereIn('award_redemptions.status', ['approved', 'delivered'])
            ->selectRaw('COALESCE(SUM(awards.price_lemo), 0) AS redeemed, SUM(CASE WHEN award_redemptions.created_at >= ? THEN 1 ELSE 0 END) AS recent', [$since30])
            ->first();
        $lemoRedeemed = (int) $redemptionTotals->redeemed;
        $redemptions30d = (int) $redemptionTotals->recent;
        $completed7d = (int) $childCounts->sum('completed_7d');
        $previousCompleted7d = (int) $childCounts->sum('previous_7d');
        $completed7dDelta = $completed7d - $previousCompleted7d;
        $completed7dDeltaPercent = $previousCompleted7d > 0
            ? (int) round($completed7dDelta / $previousCompleted7d * 100) : null;
        $completed30d = (int) $childCounts->sum('completed_30d');
        $recommendedRewardCost = $goalsCompleted > 0
            ? min(30, max(5, (int) round(($lemoEarned / max(1, $goalsCompleted)) * 3)))
            : 10;
        $rewardBalance = max(0, $lemoEarned - $lemoRedeemed);
        $rewardRedemptionRate = $lemoEarned > 0
            ? min(100, (int) round(($lemoRedeemed / $lemoEarned) * 100))
            : 0;

        $stagnantGoalsCount = (int) $childCounts->sum('stagnant');
        $stagnantGoals = Goal::forFamily($familyId)->whereIn('status', [Goal::STATUS_ACTIVE, Goal::STATUS_PENDING])
            ->where('created_at', '<=', $stagnantSince)->orderBy('created_at')->orderBy('id')->limit(3)->get();
        $stagnantGoalPreview = $stagnantGoals->map(fn ($goal) => [
            'id' => $goal->id, 'title' => $goal->title, 'child_id' => $goal->child_id,
            'status' => $goal->status, 'age_days' => (int) $goal->created_at->diffInDays($now),
        ])->values();
        $oldestStagnantGoalDays = $stagnantGoals->isNotEmpty()
            ? (int) $stagnantGoals->first()->created_at->diffInDays($now) : 0;

        // Only one source goal per child is needed for the suggested actions.
        $rankedSources = Goal::forFamily($familyId)->whereIn('status', ['active', 'pending'])
            ->select('id')->selectRaw("ROW_NUMBER() OVER (PARTITION BY child_id ORDER BY CASE WHEN status = 'active' THEN 0 ELSE 1 END, created_at, id) AS source_rank");
        $goals = Goal::query()->whereIn('id', DB::query()->fromSub($rankedSources, 'sources')
            ->select('id')->where('source_rank', 1))->get();

        $kids = User::where('family_id', $familyId)
            ->where('role', 'kid')
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        $kidsData = $kids->map(function ($kid) use ($childCounts) {
            $counts = $childCounts->get($kid->id);
            $childTotal = (int) ($counts?->total ?? 0);
            $childCompleted = (int) ($counts?->completed ?? 0);
            $childActive = (int) ($counts?->active ?? 0);
            $childRate = $childTotal > 0 ? (int) round($childCompleted / $childTotal * 100) : 0;
            $childCompleted30d = (int) ($counts?->child_completed_30d ?? 0);

            $streak = $this->streakService->getStreakData($kid);
            $status = 'inactive';
            if (($streak['current_streak'] ?? 0) > 0) {
                $status = ($streak['completed_today'] ?? false) ? 'safe' : 'risk';
            }

            return [
                'id' => $kid->id,
                'name' => $kid->name,
                'completion_rate' => $childRate,
                'completed_30d' => $childCompleted30d,
                'active_goals' => $childActive,
                'current_streak' => $streak['current_streak'] ?? 0,
                'longest_streak' => $streak['longest_streak'] ?? 0,
                'streak_status' => $status,
            ];
        })->values();

        $trendChildIds = $childCounts->filter(fn ($counts) => $counts->completed > 0)->pluck('child_id')->values();
        $trendChildUsers = User::whereIn('id', $trendChildIds)->get(['id', 'name']);
        $trendChildNames = $trendChildUsers->mapWithKeys(fn ($user) => [$user->id => $user->name]);
        $trendChildren = $trendChildIds->map(function ($childId) use ($trendChildNames) {
            return [
                'id' => $childId,
                'name' => $trendChildNames->get($childId, "Kid {$childId}"),
            ];
        })->sortBy('name')->values();

        $trend = collect(range(5, 0))->map(function ($offset) use ($familyId, $trendChildren) {
            $start = Carbon::now()->subWeeks($offset)->startOfWeek();
            $end = $start->copy()->endOfWeek();
            $weekGoals = Goal::forFamily($familyId)->where('status', Goal::STATUS_COMPLETED)
                ->whereBetween('completed_at', [$start, $end])->select('child_id')
                ->selectRaw('COUNT(*) AS total')->groupBy('child_id')->pluck('total', 'child_id');
            $total = (int) $weekGoals->sum();
            $segments = $trendChildren
                ->map(function ($child) use ($weekGoals) {
                    $count = (int) ($weekGoals[$child['id']] ?? 0);

                    return [
                        'id' => $child['id'],
                        'name' => $child['name'],
                        'count' => $count,
                    ];
                })
                ->filter(fn ($segment) => $segment['count'] > 0)
                ->values();

            return [
                'label' => $start->format('M j'),
                'week_start' => $start->toDateString(),
                'count' => $total,
                'total' => $total,
                'segments' => $segments,
            ];
        })->values();

        $familySourceGoal = $this->pickSourceGoal($goals);
        $insightStateMap = $this->activeInsightStateMap($request->user());

        $nudges = [];
        if ($goalsTotal === 0) {
            $nudges[] = $this->makeNudge(
                id: 'no_data',
                type: 'no_data',
                key: 'insights.nudges.noData',
            );
        } else {
            if ($stagnantGoalsCount > 0) {
                $stagnantSourceGoal = $stagnantGoals->first() ?: $familySourceGoal;
                $nudges[] = $this->makeNudge(
                    id: 'stagnant_goals',
                    type: 'stagnant_goals',
                    key: 'insights.nudges.stagnantGoals',
                    params: [
                        'count' => $stagnantGoalsCount,
                        'days' => $oldestStagnantGoalDays,
                    ],
                    primaryAction: $this->makeAction(
                        type: 'create_easier_goal',
                        labelKey: 'insights.actions.createEasierGoal',
                        routeName: 'goals.parent',
                        query: $this->easierGoalQuery('stagnant_goals', $stagnantSourceGoal, [
                            'insight_id' => 'stagnant_goals',
                        ]),
                    ),
                    context: [
                        'stagnant_goals_count' => $stagnantGoalsCount,
                        'oldest_stagnant_goal_days' => $oldestStagnantGoalDays,
                        'source_goal_id' => $stagnantSourceGoal?->id,
                    ],
                );
            }
            if ($completionRate < 60 && $goalsTotal >= 5) {
                $nudges[] = $this->makeNudge(
                    id: 'low_completion',
                    type: 'low_completion',
                    key: 'insights.nudges.lowCompletion',
                    params: ['rate' => $completionRate],
                    primaryAction: $this->makeAction(
                        type: 'create_easier_goal',
                        labelKey: 'insights.actions.createEasierGoal',
                        routeName: 'goals.parent',
                        query: $this->easierGoalQuery('low_completion', $familySourceGoal, [
                            'insight_id' => 'low_completion',
                        ]),
                    ),
                    context: [
                        'completion_rate' => $completionRate,
                        'goals_total' => $goalsTotal,
                        'source_goal_id' => $familySourceGoal?->id,
                    ],
                );
            }
            if ($avgCompletionDays >= 5) {
                $nudges[] = $this->makeNudge(
                    id: 'slow_completion',
                    type: 'slow_completion',
                    key: 'insights.nudges.slowCompletion',
                    params: ['days' => $avgCompletionDays],
                    primaryAction: $this->makeAction(
                        type: 'create_easier_goal',
                        labelKey: 'insights.actions.createEasierGoal',
                        routeName: 'goals.parent',
                        query: $this->easierGoalQuery('slow_completion', $familySourceGoal, [
                            'insight_id' => 'slow_completion',
                        ]),
                    ),
                    context: [
                        'avg_completion_days' => $avgCompletionDays,
                        'source_goal_id' => $familySourceGoal?->id,
                    ],
                );
            }
            if ($lemoEarned > 0 && $lemoRedeemed < (int) round($lemoEarned * 0.5)) {
                $nudges[] = $this->makeNudge(
                    id: 'low_redemption',
                    type: 'low_redemption',
                    key: 'insights.nudges.lowRedemption',
                    primaryAction: $this->makeAction(
                        type: 'create_lower_cost_reward',
                        labelKey: 'insights.actions.createLowerCostReward',
                        routeName: 'awards.parent',
                        query: [
                            'insight' => 'low_redemption',
                            'insight_id' => 'low_redemption',
                            'suggestion' => 'create_lower_cost_reward',
                            'recommended_cost' => $recommendedRewardCost,
                        ],
                    ),
                    context: [
                        'lemo_earned' => $lemoEarned,
                        'lemo_redeemed' => $lemoRedeemed,
                        'recommended_cost' => $recommendedRewardCost,
                    ],
                );
            }
            if ($completed7d > 0 && $completed30d > 0 && $completed7d < (int) round($completed30d / 4)) {
                $nudges[] = $this->makeNudge(
                    id: 'momentum_dip',
                    type: 'momentum_dip',
                    key: 'insights.nudges.momentumDip',
                    primaryAction: $this->makeAction(
                        type: 'turn_on_scheduled_goal',
                        labelKey: 'insights.actions.turnOnScheduledGoal',
                        routeName: 'scheduled-goals.index',
                        query: $this->scheduledGoalQuery('momentum_dip', $familySourceGoal, 'momentum_dip'),
                    ),
                    context: [
                        'completed_7d' => $completed7d,
                        'completed_30d' => $completed30d,
                    ],
                );
            }
            $kidRates = $kidsData->pluck('completion_rate')->filter(fn ($rate) => $rate > 0);
            $avgKidRate = $kidRates->count() ? (int) round($kidRates->avg()) : null;
            $kidsData = $kidsData
                ->map(function ($kid) use ($avgKidRate, $goals, $childCounts) {
                    $stagnantCount = (int) ($childCounts->get($kid['id'])?->stagnant ?? 0);
                    $riskScore = 0;

                    if ($kid['streak_status'] === 'risk') {
                        $riskScore += 50;
                    }
                    if ($stagnantCount > 0) {
                        $riskScore += 35;
                    }
                    if ($avgKidRate !== null && $avgKidRate > $kid['completion_rate'] + 20) {
                        $riskScore += 30;
                    }
                    if ($kid['completed_30d'] === 0 && $kid['active_goals'] > 0) {
                        $riskScore += 20;
                    }
                    if ($kid['streak_status'] === 'inactive' && $kid['active_goals'] > 0) {
                        $riskScore += 10;
                    }

                    $attentionLevel = 'good';
                    if ($riskScore >= 50) {
                        $attentionLevel = 'high';
                    } elseif ($riskScore >= 20) {
                        $attentionLevel = 'medium';
                    }

                    $sourceGoal = $attentionLevel !== 'good'
                        ? $this->pickSourceGoal($goals, (int) $kid['id'])
                        : null;

                    return array_merge($kid, [
                        'stagnant_goals' => $stagnantCount,
                        'attention_score' => $riskScore,
                        'attention_level' => $attentionLevel,
                        'recommended_action' => $attentionLevel !== 'good'
                            ? $this->makeAction(
                                type: 'create_easier_goal',
                                labelKey: 'insights.actions.createEasierGoal',
                                routeName: 'goals.parent',
                                query: $this->easierGoalQuery('kid_attention', $sourceGoal, [
                                    'child_id' => $kid['id'],
                                    'insight_id' => "kid_attention_{$kid['id']}",
                                ]),
                            )
                            : null,
                    ]);
                })
                ->sortByDesc('attention_score')
                ->values();
            $laggingKid = $avgKidRate
                ? $kidsData->first(fn ($kid) => $avgKidRate > $kid['completion_rate'] + 20)
                : null;
            $laggingKidSourceGoal = $laggingKid
                ? $this->pickSourceGoal($goals, (int) $laggingKid['id'])
                : null;
            if ($laggingKid) {
                $nudges[] = $this->makeNudge(
                    id: "kid_lagging_{$laggingKid['id']}",
                    type: 'kid_lagging',
                    key: 'insights.nudges.kidLagging',
                    params: ['name' => $laggingKid['name']],
                    primaryAction: $this->makeAction(
                        type: 'create_easier_goal',
                        labelKey: 'insights.actions.createEasierGoal',
                        routeName: 'goals.parent',
                        query: $this->easierGoalQuery('kid_lagging', $laggingKidSourceGoal, [
                            'child_id' => $laggingKid['id'],
                            'insight_id' => "kid_lagging_{$laggingKid['id']}",
                        ]),
                    ),
                    context: [
                        'child_id' => $laggingKid['id'],
                        'child_name' => $laggingKid['name'],
                        'completion_rate' => $laggingKid['completion_rate'],
                        'family_average_completion_rate' => $avgKidRate,
                        'source_goal_id' => $laggingKidSourceGoal?->id,
                    ],
                );
            }
            if (empty($nudges)) {
                $nudges[] = $this->makeNudge(
                    id: 'keep_going',
                    type: 'keep_going',
                    key: 'insights.nudges.keepGoing',
                );
            }
        }

        return [
            'isPremium' => true,
            'insightStateMap' => $insightStateMap,
            'insights' => [
                'summary' => [
                    'goals_total' => $goalsTotal,
                    'goals_completed' => $goalsCompleted,
                    'completion_rate' => $completionRate,
                    'avg_completion_days' => $avgCompletionDays,
                    'lemo_earned' => $lemoEarned,
                    'lemo_redeemed' => $lemoRedeemed,
                    'reward_balance' => $rewardBalance,
                    'reward_redemption_rate' => $rewardRedemptionRate,
                    'recommended_reward_cost' => $recommendedRewardCost,
                    'completed_7d' => $completed7d,
                    'previous_completed_7d' => $previousCompleted7d,
                    'completed_7d_delta' => $completed7dDelta,
                    'completed_7d_delta_percent' => $completed7dDeltaPercent,
                    'completed_30d' => $completed30d,
                    'redemptions_30d' => $redemptions30d,
                    'stagnant_goals_count' => $stagnantGoalsCount,
                    'oldest_stagnant_goal_days' => $oldestStagnantGoalDays,
                ],
                'kids' => $kidsData,
                'trend' => $trend,
                'trend_children' => $trendChildren,
                'stagnant_goals' => $stagnantGoalPreview,
                'nudges' => $nudges,
            ],
        ];
    }

    private function activeInsightStateMap(User $user): array
    {
        return UserInsightState::query()
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->whereNull('hidden_until')
                    ->orWhere('hidden_until', '>', now());
            })
            ->get(['insight_id', 'status', 'hidden_until'])
            ->mapWithKeys(fn (UserInsightState $state) => [
                $state->insight_id => [
                    'status' => $state->status,
                    'hidden_until' => $state->hidden_until?->toIso8601String(),
                ],
            ])
            ->all();
    }

    private function makeNudge(
        string $id,
        string $type,
        string $key,
        array $params = [],
        ?array $primaryAction = null,
        array $context = [],
    ): array {
        return [
            'id' => $id,
            'type' => $type,
            'key' => $key,
            'params' => $params,
            'context' => $context,
            'primary_action' => $primaryAction,
        ];
    }

    private function makeAction(string $type, string $labelKey, string $routeName, array $query = []): array
    {
        return [
            'type' => $type,
            'label_key' => $labelKey,
            'method' => 'get',
            'href' => route($routeName, array_filter(
                $query,
                fn ($value) => $value !== null && $value !== ''
            )),
        ];
    }

    private function pickSourceGoal($goals, ?int $childId = null): ?Goal
    {
        return $goals
            ->when($childId !== null, fn ($collection) => $collection->where('child_id', $childId))
            ->filter(fn ($goal) => in_array($goal->status, [Goal::STATUS_ACTIVE, Goal::STATUS_PENDING], true))
            ->sortBy(function ($goal) {
                $statusPriority = $goal->status === Goal::STATUS_ACTIVE ? 0 : 1;
                $createdAt = $goal->created_at?->getTimestamp() ?? 9999999999;

                return ($statusPriority * 10000000000) + $createdAt;
            })
            ->first();
    }

    private function easierGoalQuery(string $insight, ?Goal $sourceGoal, array $extra = []): array
    {
        if (! $sourceGoal) {
            return array_merge($extra, [
                'insight' => $insight,
                'suggestion' => 'create_easier_goal',
            ]);
        }

        $draft = $this->buildEasierGoalDraft($sourceGoal);

        return array_merge($extra, [
            'create' => 1,
            'insight' => $insight,
            'suggestion' => 'create_easier_goal',
            'child_id' => $sourceGoal->child_id,
            'source_goal_id' => $sourceGoal->id,
            'title' => $draft['title'],
            'description' => $draft['description'],
            'target_lemo' => $draft['target_lemo'],
            'source' => 'insight',
        ]);
    }

    private function scheduledGoalQuery(string $insight, ?Goal $sourceGoal, string $insightId): array
    {
        if (! $sourceGoal) {
            return [
                'insight' => $insight,
                'insight_id' => $insightId,
                'suggestion' => 'turn_on_scheduled_goal',
            ];
        }

        return [
            'insight' => $insight,
            'insight_id' => $insightId,
            'suggestion' => 'turn_on_scheduled_goal',
            'child_id' => $sourceGoal->child_id,
            'title' => $sourceGoal->title,
            'description' => $sourceGoal->description,
            'target_lemo' => (int) $sourceGoal->target_lemo,
        ];
    }

    private function buildEasierGoalDraft(Goal $sourceGoal): array
    {
        $title = trim((string) $sourceGoal->title);
        $description = trim((string) ($sourceGoal->description ?? ''));
        $targetLemo = max(1, (int) ceil(((int) $sourceGoal->target_lemo ?: 1) / 2));

        $easierTitle = $this->reduceFirstNumber($title);
        if ($easierTitle === $title && $title !== '') {
            $easierTitle = $title.' (mini)';
        }

        $easierDescription = $description !== ''
            ? $this->reduceFirstNumber($description)
            : $description;

        return [
            'title' => $easierTitle !== '' ? $easierTitle : $title,
            'description' => $easierDescription,
            'target_lemo' => $targetLemo,
        ];
    }

    private function reduceFirstNumber(string $value): string
    {
        return preg_replace_callback('/\d+/', function ($matches) {
            $current = (int) ($matches[0] ?? 0);
            if ($current <= 1) {
                return (string) $current;
            }

            return (string) max(1, (int) ceil($current / 2));
        }, $value, 1) ?? $value;
    }
}
