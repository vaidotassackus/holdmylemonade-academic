<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            $table->string('origin', 24)->default('manual')->after('child_id');
            $table->foreignId('scheduled_goal_id')
                ->nullable()
                ->after('origin')
                ->constrained('scheduled_goals')
                ->nullOnDelete();
        });

        DB::table('scheduled_goals')
            ->orderBy('id')
            ->get()
            ->each(function (object $scheduledGoal): void {
                $goals = DB::table('goals')
                    ->whereNull('scheduled_goal_id')
                    ->where('family_id', $scheduledGoal->family_id)
                    ->where('created_by', $scheduledGoal->user_id)
                    ->where('approved_by', $scheduledGoal->user_id)
                    ->whereNotNull('approved_at')
                    ->where('title', $scheduledGoal->title)
                    ->where('target_lemo', $scheduledGoal->target_lemo)
                    ->where('created_at', '>=', $scheduledGoal->created_at);

                if ($scheduledGoal->child_id) {
                    $goals->where('child_id', $scheduledGoal->child_id);
                }

                if ($scheduledGoal->description === null) {
                    $goals->whereNull('description');
                } else {
                    $goals->where('description', $scheduledGoal->description);
                }

                $goals->update([
                    'origin' => 'scheduled',
                    'scheduled_goal_id' => $scheduledGoal->id,
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scheduled_goal_id');
            $table->dropColumn('origin');
        });
    }
};
