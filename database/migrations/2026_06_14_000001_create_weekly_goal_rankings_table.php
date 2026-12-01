<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_goal_rankings', function (Blueprint $table) {
            $table->id();
            $table->date('week_start_date');
            $table->date('week_end_date');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('family_id')->constrained('families')->cascadeOnDelete();
            $table->unsignedInteger('completed_goals_count')->default(0);
            $table->unsignedInteger('rank');
            $table->unsignedInteger('participants_count');
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->unique(['week_start_date', 'user_id']);
            $table->index(['week_start_date', 'rank']);
            $table->index(['user_id', 'week_start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_goal_rankings');
    }
};
