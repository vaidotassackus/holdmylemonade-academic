<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievement_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('badge_type', 50); // e.g., 'lemo_earned', 'goals_completed', 'awards_redeemed', 'perfect_week'
            $table->unsignedInteger('badge_tier')->default(1); // tier level (1, 2, 3, etc.)
            $table->unsignedInteger('threshold'); // the value that was reached (100, 500, 1000)
            $table->timestamp('earned_at');
            $table->timestamps();

            $table->unique(['user_id', 'badge_type', 'badge_tier']);
            $table->index(['user_id', 'earned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('achievement_badges');
    }
};
