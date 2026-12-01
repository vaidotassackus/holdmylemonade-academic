<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_completions', function (Blueprint $table) {
            $table->timestamp('momentum_reached_at')->nullable()->after('goals_completed');
            $table->timestamp('parent_notified_at')->nullable()->after('momentum_reached_at');
            $table->index(['user_id', 'parent_notified_at'], 'daily_momentum_parent_push_lookup');
        });

        DB::table('daily_completions')
            ->where('goals_completed', '>=', 3)
            ->orderBy('id')
            ->chunkById(500, function ($completions): void {
                foreach ($completions as $completion) {
                    $earnedAt = $completion->updated_at ?? $completion->created_at ?? now();

                    DB::table('daily_completions')
                        ->where('id', $completion->id)
                        ->update(['momentum_reached_at' => $earnedAt]);

                    DB::table('achievement_badges')->insertOrIgnore([
                        'user_id' => $completion->user_id,
                        'badge_type' => 'unstoppable',
                        'badge_tier' => 1,
                        'threshold' => 3,
                        'earned_at' => $earnedAt,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        DB::table('achievement_badges')->where('badge_type', 'unstoppable')->delete();

        Schema::table('daily_completions', function (Blueprint $table) {
            $table->dropIndex('daily_momentum_parent_push_lookup');
            $table->dropColumn(['momentum_reached_at', 'parent_notified_at']);
        });
    }
};
