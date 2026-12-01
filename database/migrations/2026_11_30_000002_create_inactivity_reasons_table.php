<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('inactivity_reasons')) {
            return;
        }

        Schema::create('inactivity_reasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 24);
            $table->string('source', 24)->default('reengagement_email');
            $table->timestamp('answered_at');
            $table->timestamps();
            $table->unique(['user_id', 'source']);
            $table->index(['reason', 'answered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inactivity_reasons');
    }
};
