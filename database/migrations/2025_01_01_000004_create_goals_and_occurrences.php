<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('type', ['one_off', 'recurring'])->default('one_off');
            $table->enum('period', ['daily', 'weekly', 'monthly'])->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->time('deadline_time')->nullable();
            $table->integer('base_points')->default(10); // default Lemo per completion
            $table->boolean('requires_approval')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('goal_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->date('due_date');
            $table->enum('status', ['pending', 'submitted', 'approved', 'rejected', 'missed'])->default('pending');
            $table->integer('points_awarded')->nullable();
            $table->timestamps();
            $table->unique(['goal_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_occurrences');
        Schema::dropIfExists('goals');
    }
};
