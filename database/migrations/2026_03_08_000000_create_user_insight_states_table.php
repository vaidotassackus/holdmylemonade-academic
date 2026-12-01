<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_insight_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('insight_id', 120);
            $table->string('status', 32);
            $table->timestamp('hidden_until')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'insight_id']);
            $table->index(['user_id', 'hidden_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_insight_states');
    }
};
