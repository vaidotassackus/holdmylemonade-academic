<?php

namespace App\Console\Commands;

use App\Models\DailyCompletion;
use App\Models\Goal;
use App\Models\Streak;
use App\Models\User;
use App\Services\StreakService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class BackfillStreaks extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'streaks:backfill {--dry-run : Run without making changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill streak data for existing users based on historical goal completions';

    /**
     * Execute the console command.
     */
    public function handle(StreakService $streakService): int
    {
        $dryRun = $this->option('dry-run');

        if ($dryRun) {
            $this->info('🔍 DRY RUN MODE: No changes will be made');
        }

        $this->info('Starting streak backfill...');

        // Get all kid users
        $kids = User::where('role', 'kid')->get();

        if ($kids->isEmpty()) {
            $this->warn('No kid users found.');

            return Command::SUCCESS;
        }

        $this->info("Found {$kids->count()} kid users");
        $progressBar = $this->output->createProgressBar($kids->count());
        $progressBar->start();

        $stats = [
            'processed' => 0,
            'with_completions' => 0,
            'without_completions' => 0,
            'daily_records_created' => 0,
            'badges_awarded' => 0,
        ];

        foreach ($kids as $kid) {
            // Get all completed goals for this kid
            $completedGoals = Goal::where('child_id', $kid->id)
                ->where('status', Goal::STATUS_COMPLETED)
                ->whereNotNull('completed_at')
                ->orderBy('completed_at', 'asc')
                ->get();

            if ($completedGoals->isEmpty()) {
                $stats['without_completions']++;
                $progressBar->advance();

                continue;
            }

            $stats['with_completions']++;

            // Group completions by date
            $completionsByDate = [];
            foreach ($completedGoals as $goal) {
                $date = Carbon::parse($goal->completed_at)->startOfDay()->toDateString();
                if (! isset($completionsByDate[$date])) {
                    $completionsByDate[$date] = 0;
                }
                $completionsByDate[$date]++;
            }

            // Create daily_completion records
            if (! $dryRun) {
                foreach ($completionsByDate as $date => $count) {
                    DailyCompletion::updateOrCreate(
                        [
                            'user_id' => $kid->id,
                            'completion_date' => $date,
                        ],
                        [
                            'goals_completed' => $count,
                        ]
                    );
                    $stats['daily_records_created']++;
                }

                // Calculate streaks and persist any freezes needed by the current rules.
                $history = $streakService->calculateStreaksFromHistory($kid, true);
                $currentStreak = $history['current_streak'];
                $longestStreak = $history['longest_streak'];

                // Get last completion date
                $lastCompletion = Carbon::parse($completedGoals->last()->completed_at)->startOfDay();

                // Update or create streak record
                Streak::updateOrCreate(
                    ['user_id' => $kid->id],
                    [
                        'current_streak' => $currentStreak,
                        'longest_streak' => $longestStreak,
                        'last_completion_date' => $lastCompletion,
                    ]
                );

                // Award badges for current streak
                $streakService->checkAndAwardBadges($kid, max($currentStreak, $longestStreak), false);
            } else {
                $stats['daily_records_created'] += count($completionsByDate);
                $this->line("\n  Kid: {$kid->name} - {$completedGoals->count()} goals, {$completionsByDate->count()} unique days");
            }

            $stats['processed']++;
            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine(2);

        // Display summary
        $this->info('✅ Backfill completed!');
        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            [
                ['Kids processed', $stats['processed']],
                ['Kids with completions', $stats['with_completions']],
                ['Kids without completions', $stats['without_completions']],
                ['Daily completion records created', $stats['daily_records_created']],
            ]
        );

        if ($dryRun) {
            $this->newLine();
            $this->warn('⚠️  This was a DRY RUN. Run without --dry-run to apply changes.');
        }

        return Command::SUCCESS;
    }
}
