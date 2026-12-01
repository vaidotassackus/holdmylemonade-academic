<?php

namespace App\Console\Commands;

use App\Models\Goal;
use App\Models\WeeklyGoalRanking;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RefreshWeeklyGoalRankings extends Command
{
    protected $signature = 'weekly-goal-rankings:refresh {--date= : End date of the rolling 7-day window, in ranking timezone}';

    protected $description = 'Refresh private rolling 7-day global goal completion ranks for kids';

    public function handle(): int
    {
        $timezone = $this->rankingTimezone();
        $dateOption = $this->option('date');
        $localDate = $dateOption
            ? Carbon::parse((string) $dateOption, $timezone)
            : Carbon::now($timezone);

        $periodEndLocal = $localDate->copy()->endOfDay();
        $periodStartLocal = $localDate->copy()->subDays(6)->startOfDay();
        $periodStartUtc = $periodStartLocal->copy()->utc();
        $periodEndUtc = $periodEndLocal->copy()->utc();
        $generatedAt = now();

        $rows = Goal::query()
            ->join('users as kids', 'kids.id', '=', 'goals.child_id')
            ->where('kids.role', 'kid')
            ->withoutDemoFamilies()
            ->where('goals.status', Goal::STATUS_COMPLETED)
            ->whereNotNull('goals.completed_at')
            ->whereBetween('goals.completed_at', [$periodStartUtc, $periodEndUtc])
            ->groupBy('goals.child_id', 'goals.family_id')
            ->orderByDesc('completed_goals_count')
            ->orderBy('goals.child_id')
            ->get([
                'goals.child_id',
                'goals.family_id',
                DB::raw('COUNT(*) as completed_goals_count'),
            ]);

        $participantsCount = $rows->count();
        $rank = 0;
        $position = 0;
        $previousCompletedCount = null;

        $payload = $rows->map(function ($row) use (
            &$rank,
            &$position,
            &$previousCompletedCount,
            $periodStartLocal,
            $periodEndLocal,
            $participantsCount,
            $generatedAt
        ): array {
            $position++;
            $completedCount = (int) $row->completed_goals_count;

            if ($previousCompletedCount !== $completedCount) {
                $rank = $position;
                $previousCompletedCount = $completedCount;
            }

            return [
                'week_start_date' => $periodStartLocal->toDateString(),
                'week_end_date' => $periodEndLocal->toDateString(),
                'user_id' => (int) $row->child_id,
                'family_id' => (int) $row->family_id,
                'completed_goals_count' => $completedCount,
                'rank' => $rank,
                'participants_count' => $participantsCount,
                'generated_at' => $generatedAt,
                'created_at' => $generatedAt,
                'updated_at' => $generatedAt,
            ];
        })->all();

        DB::transaction(function () use ($periodStartLocal, $payload): void {
            WeeklyGoalRanking::query()
                ->whereDate('week_start_date', $periodStartLocal->toDateString())
                ->delete();

            if ($payload !== []) {
                WeeklyGoalRanking::query()->insert($payload);
            }
        });

        $this->info(sprintf(
            'Refreshed rolling 7-day goal rankings for %s - %s: %d participant%s.',
            $periodStartLocal->toDateString(),
            $periodEndLocal->toDateString(),
            $participantsCount,
            $participantsCount === 1 ? '' : 's',
        ));

        return self::SUCCESS;
    }

    private function rankingTimezone(): string
    {
        return (string) config(
            'services.weekly_goal_rankings.timezone',
            config('services.admin_notifications.timezone', config('app.timezone', 'UTC')),
        );
    }
}
