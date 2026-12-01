<?php

namespace App\Console\Commands;

use App\Models\Goal;
use App\Models\User;
use App\Notifications\GoalProposedToParents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class TestGoalNotification extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'test:goal-notification {--goal-id=} {--kid-id=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test sending goal notification to parents';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $goalId = $this->option('goal-id');
        $kidId = $this->option('kid-id');

        // Get a recent goal created by a kid if no goal specified
        if (! $goalId) {
            $goal = Goal::whereColumn('child_id', 'created_by')
                ->orderBy('created_at', 'desc')
                ->first();

            if (! $goal) {
                $this->error('No goals created by kids found in database');

                return 1;
            }
        } else {
            $goal = Goal::find($goalId);
            if (! $goal) {
                $this->error("Goal {$goalId} not found");

                return 1;
            }
        }

        // Get the kid who created the goal
        if ($kidId) {
            $kid = User::where('role', 'kid')->find($kidId);
        } else {
            $kid = User::where('role', 'kid')->find($goal->child_id);
        }

        if (! $kid) {
            $this->error('Kid not found');

            return 1;
        }

        // Get all parents in the kid's family
        $parents = User::where('family_id', $kid->family_id)
            ->where('role', 'parent')
            ->get();

        if ($parents->isEmpty()) {
            $this->error("No parents found in family {$kid->family_id}");

            return 1;
        }

        $this->info('Testing notification for:');
        $this->info("  Goal: {$goal->title} (ID: {$goal->id})");
        $this->info("  Kid: {$kid->name} (ID: {$kid->id})");
        $this->info("  Family: {$kid->family_id}");
        $this->info("  Parents ({$parents->count()}):");
        foreach ($parents as $parent) {
            $this->info("    - {$parent->name} ({$parent->email})");
        }

        $this->info("\nSending notification...");
        $locale = app()->getLocale();
        $this->info("Using locale: {$locale}");

        try {
            Notification::send($parents, new GoalProposedToParents($goal, $kid, $locale));
            $this->info('✓ Notification sent successfully!');
            $this->info("\nCheck Mailpit at http://localhost:8025 to see the emails.");

            return 0;
        } catch (\Throwable $e) {
            $this->error('✗ Failed to send notification:');
            $this->error($e->getMessage());
            $this->error($e->getTraceAsString());

            return 1;
        }
    }
}
