<?php

namespace App\Console\Commands;

use App\Models\DailyCompletion;
use App\Models\Streak;
use App\Models\StreakFreeze;
use App\Models\User;
use App\Services\StreakService;
use Illuminate\Console\Command;

class RecalculateStreaks extends Command
{
    protected $signature = 'streaks:recalculate {--dry-run : Show changes without writing them}';

    protected $description = 'Recalculate all kid streaks using the current weekly freeze rules';

    public function handle(StreakService $streakService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $query = User::query()
            ->where('role', 'kid')
            ->with('family:id,is_premium')
            ->orderBy('id');
        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('No kid users found.');

            return self::SUCCESS;
        }

        $changed = 0;
        $freezesCreated = 0;
        $progress = $this->output->createProgressBar($total);
        $progress->start();

        $query->chunkById(100, function ($kids) use (
            $streakService,
            $dryRun,
            &$changed,
            &$freezesCreated,
            $progress,
        ): void {
            foreach ($kids as $kid) {
                $existing = Streak::query()->where('user_id', $kid->id)->first();
                $freezeCountBefore = StreakFreeze::query()->where('user_id', $kid->id)->count();
                $history = $streakService->calculateStreaksFromHistory($kid, ! $dryRun);
                $lastCompletionDate = DailyCompletion::query()
                    ->where('user_id', $kid->id)
                    ->max('completion_date');

                $hasChanged = ! $existing
                    || (int) $existing->current_streak !== $history['current_streak']
                    || (int) $existing->longest_streak !== $history['longest_streak']
                    || $existing->last_completion_date?->toDateString() !== $lastCompletionDate;

                if ($hasChanged) {
                    $changed++;
                }

                if (! $dryRun) {
                    Streak::query()->updateOrCreate(
                        ['user_id' => $kid->id],
                        [
                            'current_streak' => $history['current_streak'],
                            'longest_streak' => $history['longest_streak'],
                            'last_completion_date' => $lastCompletionDate,
                        ],
                    );

                    $streakService->checkAndAwardBadges(
                        $kid,
                        max($history['current_streak'], $history['longest_streak']),
                        false,
                    );

                    $freezeCountAfter = StreakFreeze::query()->where('user_id', $kid->id)->count();
                    $freezesCreated += max(0, $freezeCountAfter - $freezeCountBefore);
                }

                $progress->advance();
            }
        });

        $progress->finish();
        $this->newLine(2);
        $this->table(
            ['Metric', 'Count'],
            [
                ['Kids processed', $total],
                ['Streak records changed', $changed],
                ['Weekly freezes created', $dryRun ? 'dry run' : $freezesCreated],
            ],
        );

        if ($dryRun) {
            $this->warn('Dry run complete. No streaks or freezes were changed.');
        }

        return self::SUCCESS;
    }
}
