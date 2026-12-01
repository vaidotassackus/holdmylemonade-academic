<?php

namespace App\Console\Commands;

use App\Models\Family;
use App\Models\Goal;
use App\Models\ScheduledGoal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ProcessScheduledGoals extends Command
{
    private const FAMILY_ACTIVITY_WINDOW_DAYS = 14;

    private array $familyActivityCache = [];

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scheduled-goals:process';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process scheduled goals and create actual goals for premium families';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Processing scheduled goals...');

        $today = Carbon::today();
        $goalsCreated = 0;

        // Get all active scheduled goals that need processing
        $scheduledGoals = ScheduledGoal::where('is_active', true)
            ->where(function ($query) use ($today) {
                $query->whereNull('next_generation_date')
                    ->orWhere('next_generation_date', '<=', $today);
            })
            ->with(['family', 'child'])
            ->get();

        foreach ($scheduledGoals as $scheduledGoal) {
            // Check if family is premium
            if (! $scheduledGoal->family || ! $scheduledGoal->family->hasActivePremium()) {
                $this->warn("Skipping scheduled goal #{$scheduledGoal->id} - family is not premium");

                continue;
            }

            if (! $this->familyHasRecentActivity((int) $scheduledGoal->family_id)) {
                $this->warn("Skipping scheduled goal #{$scheduledGoal->id} - no family activity in the last ".self::FAMILY_ACTIVITY_WINDOW_DAYS.' days');

                continue;
            }

            // Determine which kids to create goals for
            $kids = [];
            if ($scheduledGoal->child_id) {
                // Specific kid
                $kids = [$scheduledGoal->child];
            } else {
                // All kids in family
                $kids = User::where('family_id', $scheduledGoal->family_id)
                    ->where('role', 'kid')
                    ->get();
            }

            // Create goal for each kid
            foreach ($kids as $kid) {
                if (! $kid) {
                    continue;
                }

                $goal = Goal::create([
                    'family_id' => $scheduledGoal->family_id,
                    'child_id' => $kid->id,
                    'origin' => Goal::ORIGIN_SCHEDULED,
                    'scheduled_goal_id' => $scheduledGoal->id,
                    'title' => $scheduledGoal->title,
                    'description' => $scheduledGoal->description,
                    'target_lemo' => $scheduledGoal->target_lemo,
                    'status' => 'active', // Auto-approve scheduled goals
                    'created_by' => $scheduledGoal->user_id,
                    'approved_by' => $scheduledGoal->user_id,
                    'created_by_parent' => true,
                    'approved_at' => now(),
                ]);

                $goalsCreated++;
                $this->info("Created goal #{$goal->id} for kid {$kid->name}");
            }

            // Update next generation date
            $scheduledGoal->last_generated_at = now();
            $scheduledGoal->next_generation_date = $this->calculateNextDate($scheduledGoal);
            $scheduledGoal->save();

            $this->info("Updated scheduled goal #{$scheduledGoal->id}, next run: {$scheduledGoal->next_generation_date}");
        }

        $this->info("✅ Processed {$scheduledGoals->count()} scheduled goals, created {$goalsCreated} goals");

        return 0;
    }

    /**
     * Calculate the next generation date based on frequency
     */
    private function calculateNextDate(ScheduledGoal $scheduledGoal): Carbon
    {
        $now = Carbon::today();

        switch ($scheduledGoal->frequency) {
            case 'daily':
                return $now->addDay();

            case 'weekly':
                // Find next occurrence of the specified day of week
                $targetDay = $scheduledGoal->day_of_week ?? 0; // 0 = Monday
                $next = $now->addDay();
                if ($targetDay === 7) {
                    while (! $next->isWeekday()) {
                        $next->addDay();
                    }

                    return $next;
                }
                while ($next->dayOfWeekIso - 1 != $targetDay) {
                    $next->addDay();
                }

                return $next;

            case 'monthly':
                // Next month on the same day
                $targetDay = $scheduledGoal->day_of_month ?? 1;
                $next = $now->addMonth()->startOfMonth()->addDays($targetDay - 1);

                // Handle months with fewer days
                if ($next->day != $targetDay && $targetDay > 28) {
                    $next = $now->addMonth()->endOfMonth();
                }

                return $next;

            default:
                return $now->addDay();
        }
    }

    private function familyHasRecentActivity(int $familyId): bool
    {
        if (array_key_exists($familyId, $this->familyActivityCache)) {
            return $this->familyActivityCache[$familyId];
        }

        $cutoff = now()->subDays(self::FAMILY_ACTIVITY_WINDOW_DAYS);

        return $this->familyActivityCache[$familyId] = User::where('family_id', $familyId)
            ->where('last_seen_at', '>=', $cutoff)
            ->exists();
    }
}
