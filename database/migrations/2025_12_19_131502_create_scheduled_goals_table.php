<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scheduled_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // Parent who created it
            $table->foreignId('child_id')->nullable()->constrained('users')->onDelete('cascade'); // Kid (null = all kids)
            $table->string('title');
            $table->text('description')->nullable();
            $table->integer('target_lemo')->default(10);
            $table->enum('frequency', ['daily', 'weekly', 'monthly'])->default('daily');
            $table->integer('day_of_week')->nullable(); // 0-6 for weekly (0 = Monday)
            $table->integer('day_of_month')->nullable(); // 1-31 for monthly
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_generated_at')->nullable();
            $table->date('next_generation_date')->nullable();
            $table->timestamps();

            $table->index(['family_id', 'is_active']);
            $table->index('next_generation_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_goals');
    }
};
