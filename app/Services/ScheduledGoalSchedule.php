<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * When a routine (scheduled goal) next creates its goal, as the web form
 * explains it: daily means tomorrow, weekly the next given weekday
 * (0 = Monday ... 6 = Sunday, 7 = the next weekday), monthly the given day
 * of next month, moved to the month's last day when that month is shorter.
 */
class ScheduledGoalSchedule
{
    public const WEEKDAYS = 7;

    public static function nextDate(string $frequency, ?int $dayOfWeek, ?int $dayOfMonth, ?CarbonInterface $today = null): Carbon
    {
        $today = Carbon::instance($today ?? Carbon::today())->startOfDay();

        if ($frequency === 'weekly') {
            $target = $dayOfWeek ?? 0;
            $next = $today->copy()->addDay();

            if ($target === self::WEEKDAYS) {
                while (! $next->isWeekday()) {
                    $next->addDay();
                }

                return $next;
            }

            while ($next->dayOfWeekIso - 1 !== $target) {
                $next->addDay();
            }

            return $next;
        }

        if ($frequency === 'monthly') {
            $month = $today->copy()->startOfMonth()->addMonthNoOverflow();

            return $month->day(min(max($dayOfMonth ?? 1, 1), $month->daysInMonth));
        }

        return $today->copy()->addDay();
    }
}
