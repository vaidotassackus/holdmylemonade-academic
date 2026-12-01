<?php

namespace App\Console\Commands;

use App\Models\Goal;
use App\Services\OccurrenceGenerator;
use Illuminate\Console\Command;

class GenerateOccurrences extends Command
{
    protected $signature = 'goals:generate-occurrences {--days=30}';

    protected $description = 'Generate upcoming occurrences for recurring goals';

    public function handle(OccurrenceGenerator $gen): int
    {
        $days = (int) $this->option('days');
        Goal::where('type', 'recurring')->where('is_active', true)->chunk(200, function ($goals) use ($gen, $days) {
            foreach ($goals as $g) {
                $gen->generateForGoal($g, $days);
            }
        });
        $this->info('Occurrences generated.');

        return self::SUCCESS;
    }
}
