<?php

namespace App\Services;

use App\Models\DailyCompletion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class WeeklyStreakService
{
    public const DAYS_PER_WEEK = 7;

    public function getData(User $child, ?Carbon $now = null): array
    {
        $timezone = $child->preferredTimezone();
        $today = ($now ?? Carbon::now($timezone))->copy()->timezone($timezone)->startOfDay();
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(self::DAYS_PER_WEEK - 1);

        if ($child->role !== 'kid') {
            return $this->emptyData($weekStart, $weekEnd, $today);
        }

        $completionDates = DailyCompletion::query()
            ->where('user_id', $child->id)
            ->orderBy('completion_date')
            ->pluck('completion_date')
            ->map(fn ($date) => Carbon::parse($date, $timezone)->startOfDay())
            ->unique(fn (Carbon $date) => $date->toDateString())
            ->values();

        $activeWeeks = $completionDates
            ->map(fn (Carbon $date) => $date->copy()->startOfWeek(Carbon::MONDAY)->toDateString())
            ->unique()
            ->sort()
            ->values();

        [$currentStreak, $longestStreak] = $this->calculateStreaks($activeWeeks, $weekStart, $timezone);
        $completedDateSet = $completionDates
            ->filter(fn (Carbon $date) => $date->betweenIncluded($weekStart, $weekEnd))
            ->mapWithKeys(fn (Carbon $date) => [$date->toDateString() => true]);

        $days = collect(range(0, self::DAYS_PER_WEEK - 1))
            ->map(function (int $offset) use ($weekStart, $today, $completedDateSet): array {
                $date = $weekStart->copy()->addDays($offset);
                $dateString = $date->toDateString();

                return [
                    'date' => $dateString,
                    'completed' => $completedDateSet->has($dateString),
                    'is_today' => $date->isSameDay($today),
                    'is_future' => $date->gt($today),
                ];
            })
            ->all();

        $completedDays = $completedDateSet->count();

        return [
            'current_streak' => $currentStreak,
            'longest_streak' => $longestStreak,
            'start_date' => $weekStart->toDateString(),
            'end_date' => $weekEnd->toDateString(),
            'completed_days' => $completedDays,
            'total_days' => self::DAYS_PER_WEEK,
            'is_complete' => $completedDays === self::DAYS_PER_WEEK,
            'days' => $days,
        ];
    }

    private function calculateStreaks(Collection $activeWeeks, Carbon $currentWeekStart, string $timezone): array
    {
        if ($activeWeeks->isEmpty()) {
            return [0, 0];
        }

        $run = 0;
        $longest = 0;
        $previous = null;

        foreach ($activeWeeks as $weekDate) {
            $week = Carbon::parse($weekDate, $timezone)->startOfWeek(Carbon::MONDAY);
            $run = $previous && $previous->copy()->addWeek()->isSameDay($week)
                ? $run + 1
                : 1;
            $longest = max($longest, $run);
            $previous = $week;
        }

        $previousWeekStart = $currentWeekStart->copy()->subWeek();
        $current = $previous && ($previous->isSameDay($currentWeekStart) || $previous->isSameDay($previousWeekStart))
            ? $run
            : 0;

        return [$current, $longest];
    }

    private function emptyData(Carbon $weekStart, Carbon $weekEnd, Carbon $today): array
    {
        return [
            'current_streak' => 0,
            'longest_streak' => 0,
            'start_date' => $weekStart->toDateString(),
            'end_date' => $weekEnd->toDateString(),
            'completed_days' => 0,
            'total_days' => self::DAYS_PER_WEEK,
            'is_complete' => false,
            'days' => collect(range(0, self::DAYS_PER_WEEK - 1))
                ->map(function (int $offset) use ($weekStart, $today): array {
                    $date = $weekStart->copy()->addDays($offset);

                    return [
                        'date' => $date->toDateString(),
                        'completed' => false,
                        'is_today' => $date->isSameDay($today),
                        'is_future' => $date->gt($today),
                    ];
                })
                ->all(),
        ];
    }
}
