<?php

namespace App\Services;

use App\Models\User;
use App\Models\WeeklyGoalRanking;
use Illuminate\Support\Carbon;

class WeeklyGoalRankingService
{
    public function currentForKid(User $user): ?array
    {
        if ($user->role !== 'kid') {
            return null;
        }

        return $this->currentForKidIds([(int) $user->id])[(int) $user->id] ?? null;
    }

    public function currentForKidIds(iterable $kidIds): array
    {
        $ids = collect($kidIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $periodEndDate = $this->latestPeriodEndDate()
            ?? now($this->rankingTimezone())->endOfDay()->toDateString();

        return WeeklyGoalRanking::query()
            ->whereIn('user_id', $ids)
            ->whereDate('week_end_date', $periodEndDate)
            ->get()
            ->mapWithKeys(fn (WeeklyGoalRanking $ranking) => [
                (int) $ranking->user_id => $this->present($ranking),
            ])
            ->all();
    }

    private function present(WeeklyGoalRanking $ranking): array
    {
        return [
            'rank' => (int) $ranking->rank,
            'completed_goals_count' => (int) $ranking->completed_goals_count,
            'participants_count' => (int) $ranking->participants_count,
            'week_start_date' => $ranking->week_start_date?->toDateString(),
            'week_end_date' => $ranking->week_end_date?->toDateString(),
            'generated_at' => $ranking->generated_at?->toISOString(),
        ];
    }

    private function rankingTimezone(): string
    {
        return (string) config(
            'services.weekly_goal_rankings.timezone',
            config('services.admin_notifications.timezone', config('app.timezone', 'UTC')),
        );
    }

    private function latestPeriodEndDate(): ?string
    {
        $date = WeeklyGoalRanking::query()->max('week_end_date');

        return $date
            ? Carbon::parse((string) $date, $this->rankingTimezone())->toDateString()
            : null;
    }
}
