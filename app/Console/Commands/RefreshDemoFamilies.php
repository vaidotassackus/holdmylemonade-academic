<?php

namespace App\Console\Commands;

use App\Models\Award;
use App\Models\Family;
use App\Support\DemoFamily;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoFamilySeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The demo seeder sets every deadline relative to now(), so the demo only looks
 * healthy on the day it was seeded. Left alone it rots: on 2026-10-12 the demo
 * had been seeded on 2026-09-24, so every goal was overdue and the kid screen
 * greeted visitors with "0 done, 0%". The demo is the main trial surface, so
 * this runs on a schedule to keep it on its first day.
 */
class RefreshDemoFamilies extends Command
{
    protected $signature = 'demo:refresh {--dry-run : Report the current demo age and change nothing}';

    protected $description = 'Re-seed the demo families so their goals and deadlines stay fresh';

    public function handle(): int
    {
        $families = Family::query()
            ->whereIn('id', $this->demoFamilyIds())
            ->get(['id', 'name']);

        foreach ($families as $family) {
            // Awards, not families or goals. families.created_at never moves
            // because the seeder uses updateOrCreate, and goal timestamps are
            // deliberately backdated to build a history. Awards are the only
            // rows written with a plain now(), so they date the last run.
            $lastSeeded = Award::query()
                ->where('family_id', $family->id)
                ->max('created_at');
            $lastSeeded = $lastSeeded ? CarbonImmutable::parse($lastSeeded) : null;

            $this->line(sprintf(
                '  family #%d "%s" last seeded %s (%s)',
                $family->id,
                $family->name,
                $lastSeeded?->toDateString() ?? 'never',
                $lastSeeded ? $lastSeeded->diffForHumans() : 'no goals',
            ));
        }

        if ($this->option('dry-run')) {
            $this->info('Dry run, nothing re-seeded.');

            return self::SUCCESS;
        }

        try {
            // The seeder rebuilds goals, awards and redemptions for each locale.
            // One transaction so a half rebuilt demo never reaches a visitor.
            DB::transaction(function (): void {
                $this->callSilent('db:seed', ['--class' => DemoFamilySeeder::class, '--force' => true]);
            });
        } catch (Throwable $e) {
            $this->error('Demo refresh failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Demo families re-seeded.');

        return self::SUCCESS;
    }

    /**
     * @return array<int, int>
     */
    private function demoFamilyIds(): array
    {
        return \App\Models\User::query()
            ->whereIn('email', DemoFamily::allEmails())
            ->pluck('family_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
