<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\GoalOccurrence;
use Illuminate\Support\Carbon;

class OccurrenceGenerator
{
    /** Generate next N days/weeks/months occurrences for active recurring goals. */
    public function generateForGoal(Goal $goal, int $horizonDays = 30): void
    {
        if ($goal->type !== 'recurring' || ! $goal->is_active) {
            return;
        }
        $start = max(today(), optional($goal->start_date)->toImmutable() ?? today());
        $end = optional($goal->end_date)->toImmutable() ?? today()->addDays($horizonDays);

        $cursor = $start;
        while ($cursor <= $end) {
            if ($goal->period === 'daily') {
                $this->upsertOccurrence($goal, $cursor);
                $cursor = $cursor->addDay();
            } elseif ($goal->period === 'weekly') {
                $this->upsertOccurrence($goal, $cursor->nextOrSame(Carbon::MONDAY));
                $cursor = $cursor->addWeek();
            } else { // monthly
                $this->upsertOccurrence($goal, $cursor->firstOfMonth());
                $cursor = $cursor->addMonth();
            }
        }
    }

    protected function upsertOccurrence(Goal $goal, Carbon $due): void
    {
        GoalOccurrence::firstOrCreate([
            'goal_id' => $goal->id,
            'due_date' => $due->toDateString(),
        ]);
    }
}
