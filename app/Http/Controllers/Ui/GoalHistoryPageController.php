<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\Goal;
use App\Models\GoalReflection;
use App\Models\StreakFreeze;
use App\Models\WalletTransaction;
use App\Services\StreakService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class GoalHistoryPageController extends Controller
{
    public function __construct(private StreakService $streakService) {}

    public function index(Request $request)
    {
        $history = $this->history($request);

        return inertia('Goals/History', [
            'goalsByMonth' => $history['goalsByMonth'],
            'pagination' => $history['pagination'],
            'stats' => $history['stats'],
            'monthlyTrend' => $history['monthlyTrend'],
            'filters' => $history['filters'],
            'freezeDates' => $history['freezeDates'],
            'calendarCompletions' => $history['calendarCompletions'],
        ]);
    }

    /**
     * GET /api/v1/goals/history: the same history for the native app, as a
     * flat page of goals (the app groups them by month in its own language)
     * with each goal's reflection.
     */
    public function json(Request $request): JsonResponse
    {
        $history = $this->history($request);
        $user = $request->user();

        $reflections = GoalReflection::query()
            ->where('user_id', $user->id)
            ->whereIn('goal_id', $history['goals']->pluck('id'))
            ->get()
            ->keyBy('goal_id');

        return response()->json([
            'goals' => $history['goals']->map(function (Goal $goal) use ($reflections) {
                $reflection = $reflections->get($goal->id);

                return $this->mapHistoryGoal($goal) + [
                    'reflection' => $reflection ? [
                        'content' => (string) $reflection->content,
                        'feeling' => $reflection->feeling,
                    ] : null,
                ];
            })->values(),
            'pagination' => $history['pagination'],
            'stats' => $history['stats'],
            'monthly_trend' => $history['monthlyTrend'],
            'calendar' => $history['calendarCompletions'],
            'freeze_dates' => $history['freezeDates'],
            'feelings' => GoalReflection::FEELINGS,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function history(Request $request): array
    {
        $user = $request->user();
        abort_unless($user?->role === 'kid', 403);

        $familyId = $user->family_id;
        $timezone = $this->timezoneFor($request, $user->preferredTimezone());

        // Date range filters
        $fromDate = $request->input('from')
            ? Carbon::parse($request->input('from'), $timezone)->startOfDay()
            : null;
        $toDate = $request->input('to')
            ? Carbon::parse($request->input('to'), $timezone)->endOfDay()
            : null;

        // Build query for completed goals
        $query = Goal::where('family_id', $familyId)
            ->where('child_id', $user->id)
            ->where('status', Goal::STATUS_COMPLETED);

        // Apply date filters
        if ($fromDate) {
            $query->where('completed_at', '>=', $fromDate->copy()->utc());
        }
        if ($toDate) {
            $query->where('completed_at', '<=', $toDate->copy()->utc());
        }

        $paginatedGoals = (clone $query)
            ->orderBy('completed_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        // Group only the current page by month for a compact history list.
        $goalsByMonth = $paginatedGoals->getCollection()->groupBy(function ($goal) use ($timezone) {
            return $goal->completed_at
                ? $goal->completed_at->copy()->timezone($timezone)->format('Y-m')
                : 'unknown';
        })->map(function ($goals, $monthKey) {
            if ($monthKey === 'unknown') {
                return [
                    'label' => 'Unknown',
                    'goals' => $goals->map(fn ($goal) => $this->mapHistoryGoal($goal))->values(),
                ];
            }

            $date = Carbon::createFromFormat('Y-m', $monthKey);

            return [
                'label' => $date->format('F Y'),
                'month' => $monthKey,
                'goals' => $goals->map(fn ($goal) => $this->mapHistoryGoal($goal))->values(),
            ];
        })->values();

        $calendarCompletions = (clone $query)
            ->whereNotNull('completed_at')
            ->get(['completed_at'])
            ->groupBy(fn ($goal) => $goal->completed_at->copy()->timezone($timezone)->toDateString())
            ->map(fn ($goals, $date) => [
                'date' => $date,
                'count' => $goals->count(),
            ])
            ->values();

        // Calculate stats
        $allCompletedGoals = Goal::where('family_id', $familyId)
            ->where('child_id', $user->id)
            ->where('status', Goal::STATUS_COMPLETED)
            ->get(['id', 'target_lemo', 'completed_at', 'created_at']);

        $totalCompleted = $allCompletedGoals->count();
        if (Schema::hasTable('wallet_transactions')) {
            $totalLemoEarned = (int) WalletTransaction::where('user_id', $user->id)
                ->where('amount', '>', 0)
                ->sum('amount');
        } else {
            $totalLemoEarned = (int) $allCompletedGoals->sum('target_lemo');
        }

        // Streak data
        $streakData = $this->streakService->getStreakData($user);
        $currentStreak = $streakData['current_streak'] ?? 0;
        $longestStreak = $streakData['longest_streak'] ?? 0;

        // Calculate next milestone
        $milestones = [10, 25, 50, 100, 250, 500, 1000];
        $nextMilestone = null;
        $milestoneProgress = 0;
        foreach ($milestones as $milestone) {
            if ($totalCompleted < $milestone) {
                $nextMilestone = $milestone;
                $previousMilestone = array_search($milestone, $milestones) > 0
                    ? $milestones[array_search($milestone, $milestones) - 1]
                    : 0;
                $milestoneProgress = $previousMilestone > 0
                    ? (int) round((($totalCompleted - $previousMilestone) / ($milestone - $previousMilestone)) * 100)
                    : (int) round(($totalCompleted / $milestone) * 100);
                break;
            }
        }

        // Monthly trend data for chart (last 6 months)
        $monthlyTrend = collect(range(5, 0))->map(function ($monthsAgo) use ($familyId, $timezone, $user) {
            $start = Carbon::now($timezone)->subMonthsNoOverflow($monthsAgo)->startOfMonth();
            $end = $start->copy()->endOfMonth();

            $count = Goal::where('family_id', $familyId)
                ->where('child_id', $user->id)
                ->where('status', Goal::STATUS_COMPLETED)
                ->whereBetween('completed_at', [$start->copy()->utc(), $end->copy()->utc()])
                ->count();

            return [
                'label' => $start->format('M'),
                'month' => $start->format('Y-m'),
                'count' => $count,
            ];
        })->values();

        $freezeDatesQuery = StreakFreeze::query()
            ->where('user_id', $user->id);

        if ($fromDate) {
            $freezeDatesQuery->whereDate('freeze_date', '>=', $fromDate->toDateString());
        }
        if ($toDate) {
            $freezeDatesQuery->whereDate('freeze_date', '<=', $toDate->toDateString());
        }

        $freezeDates = $freezeDatesQuery
            ->orderBy('freeze_date', 'desc')
            ->pluck('freeze_date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->values();

        return [
            'goals' => $paginatedGoals->getCollection(),
            'goalsByMonth' => $goalsByMonth,
            'pagination' => [
                'current_page' => $paginatedGoals->currentPage(),
                'last_page' => $paginatedGoals->lastPage(),
                'per_page' => $paginatedGoals->perPage(),
                'total' => $paginatedGoals->total(),
                'from' => $paginatedGoals->firstItem(),
                'to' => $paginatedGoals->lastItem(),
            ],
            'stats' => [
                'total_completed' => $totalCompleted,
                'total_lemo_earned' => $totalLemoEarned,
                'current_streak' => $currentStreak,
                'longest_streak' => $longestStreak,
                'next_milestone' => $nextMilestone,
                'milestone_progress' => $milestoneProgress,
            ],
            'monthlyTrend' => $monthlyTrend,
            'filters' => [
                'from' => $fromDate?->format('Y-m-d'),
                'to' => $toDate?->format('Y-m-d'),
            ],
            'freezeDates' => $freezeDates,
            'calendarCompletions' => $calendarCompletions,
        ];
    }

    private function mapHistoryGoal(Goal $goal): array
    {
        return [
            'id' => $goal->id,
            'title' => $goal->title,
            'description' => $goal->description,
            'target_lemo' => $goal->target_lemo,
            'completed_at' => $goal->completed_at?->toISOString(),
            'created_at' => $goal->created_at?->toISOString(),
        ];
    }

    private function timezoneFor(Request $request, string $fallback): string
    {
        $timezone = $request->header('X-User-Timezone');

        return $timezone && in_array($timezone, \DateTimeZone::listIdentifiers(), true)
            ? $timezone
            : $fallback;
    }
}
