<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\ProductMomentImpression;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DashboardProductMomentService
{
    private const COMEBACK_COOLDOWN_DAYS = 30;

    private const COMEBACK_MIN_INACTIVE_DAYS = 5;

    private const COMEBACK_MAX_INACTIVE_DAYS = 7;

    /** Shared with near-reward:send so the push and the on-screen moment agree. */
    public const NEAR_REWARD_MIN_PROGRESS = 80;

    public function forUser(User $user, array $rewardProgresses): ?array
    {
        if (! $user->family_id || ! in_array($user->role, ['parent', 'kid'], true)) {
            return null;
        }

        $audienceKey = ProductMomentImpression::audienceKey($user);

        return $this->comebackMomentFor($user, $audienceKey)
            ?? $this->nearRewardMomentFor($user, $rewardProgresses, $audienceKey);
    }

    private function comebackMomentFor(User $user, string $audienceKey): ?array
    {
        $recentlyShown = ProductMomentImpression::query()
            ->where('family_id', $user->family_id)
            ->where('audience_key', $audienceKey)
            ->where('moment_type', 'comeback')
            ->where('shown_at', '>=', now()->subDays(self::COMEBACK_COOLDOWN_DAYS))
            ->exists();

        if ($recentlyShown) {
            return null;
        }

        $timezone = $user->preferredTimezone();
        $now = Carbon::now($timezone);
        $today = $now->toDateString();
        $windowStart = $now->copy()->subDays(self::COMEBACK_MAX_INACTIVE_DAYS + 1)->startOfDay()->utc();
        $windowEnd = $now->copy()->endOfDay()->utc();

        $goals = Goal::query()
            ->with('child:id,name,role')
            ->where('family_id', $user->family_id)
            ->where('status', Goal::STATUS_COMPLETED)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$windowStart, $windowEnd])
            ->when($user->role === 'kid', fn ($query) => $query->where('child_id', $user->id))
            ->orderByDesc('completed_at')
            ->get(['id', 'child_id', 'title', 'completed_at']);

        $candidate = $goals
            ->groupBy('child_id')
            ->map(fn (Collection $childGoals) => $this->comebackCandidateForChild(
                $childGoals,
                $timezone,
                $today,
                $now,
            ))
            ->filter()
            ->sortByDesc('completed_at')
            ->first();

        if (! is_array($candidate)) {
            return null;
        }

        $subjectKey = "kid:{$candidate['child_id']}:date:{$today}";
        if ($this->hasSeen($user, $audienceKey, 'comeback', $subjectKey)) {
            return null;
        }

        $goalPath = $user->role === 'parent' ? '/family-goals' : '/goals';

        return [
            'type' => 'comeback',
            'subject_key' => $subjectKey,
            'child_id' => $candidate['child_id'],
            'child_name' => $candidate['child_name'],
            'goal_id' => $candidate['goal_id'],
            'goal_title' => $candidate['goal_title'],
            'inactive_days' => $candidate['inactive_days'],
            'href' => $goalPath.'?'.http_build_query([
                'tab' => 'completed',
                'goal' => $candidate['goal_id'],
                'source' => 'dashboard_comeback',
            ]),
        ];
    }

    private function comebackCandidateForChild(
        Collection $goals,
        string $timezone,
        string $today,
        Carbon $now,
    ): ?array {
        $datedGoals = $goals->map(fn (Goal $goal) => [
            'goal' => $goal,
            'date' => $goal->completed_at->copy()->timezone($timezone)->toDateString(),
        ]);
        $todayGoal = $datedGoals->first(fn (array $item) => $item['date'] === $today);
        $previousDate = $datedGoals
            ->pluck('date')
            ->unique()
            ->first(fn (string $date) => $date !== $today);

        if (! $todayGoal || ! $previousDate) {
            return null;
        }

        $previousDay = Carbon::createFromFormat('Y-m-d', $previousDate, $timezone)->startOfDay();
        $inactiveDays = max(0, (int) $previousDay->diffInDays($now->copy()->startOfDay()) - 1);

        if ($inactiveDays < self::COMEBACK_MIN_INACTIVE_DAYS || $inactiveDays > self::COMEBACK_MAX_INACTIVE_DAYS) {
            return null;
        }

        /** @var Goal $goal */
        $goal = $todayGoal['goal'];

        return [
            'child_id' => (int) $goal->child_id,
            'child_name' => $goal->child?->name ?? '',
            'goal_id' => (int) $goal->id,
            'goal_title' => $goal->title,
            'inactive_days' => $inactiveDays,
            'completed_at' => $goal->completed_at->getTimestamp(),
        ];
    }

    private function nearRewardMomentFor(User $user, array $rewardProgresses, string $audienceKey): ?array
    {
        $candidates = collect($rewardProgresses)
            ->filter(fn (array $progress) => (int) ($progress['progress'] ?? 0) >= self::NEAR_REWARD_MIN_PROGRESS
                && (int) ($progress['remaining_lemo'] ?? 0) > 0
                && ! empty($progress['award_id']))
            ->sortBy([
                ['remaining_lemo', 'asc'],
                ['progress', 'desc'],
            ]);

        foreach ($candidates as $candidate) {
            $subjectKey = "kid:{$candidate['child_id']}:award:{$candidate['award_id']}";
            if ($this->hasSeen($user, $audienceKey, 'near_reward', $subjectKey)) {
                continue;
            }

            $href = $user->role === 'parent'
                ? '/family-goals?'.http_build_query([
                    'create' => 1,
                    'child_id' => $candidate['child_id'],
                    'target_lemo' => $candidate['remaining_lemo'],
                    'source' => 'dashboard_near_reward',
                ])
                : '/awards?source=dashboard_near_reward';

            return [
                'type' => 'near_reward',
                'subject_key' => $subjectKey,
                'child_id' => (int) $candidate['child_id'],
                'child_name' => $candidate['child_name'],
                'award_id' => (int) $candidate['award_id'],
                'award_title' => $candidate['award_title'],
                'remaining_lemo' => (int) $candidate['remaining_lemo'],
                'progress' => (int) $candidate['progress'],
                'href' => $href,
            ];
        }

        return null;
    }

    private function hasSeen(User $user, string $audienceKey, string $momentType, string $subjectKey): bool
    {
        $fingerprint = ProductMomentImpression::fingerprint(
            (int) $user->family_id,
            $audienceKey,
            $momentType,
            $subjectKey,
        );

        return ProductMomentImpression::query()
            ->where('fingerprint', $fingerprint)
            ->exists();
    }
}
