<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_challenges', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('family_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('type');
            $table->string('title');
            $table->unsignedInteger('target_count');
            $table->unsignedInteger('reward_per_kid')->default(10);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('active');
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('rewarded_at')->nullable();
            $table->timestamps();

            $table->index(['family_id', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_challenges');
    }
};
