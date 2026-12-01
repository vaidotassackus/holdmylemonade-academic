<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('award_saving_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('child_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('award_id')->nullable()->constrained('awards')->nullOnDelete();
            $table->timestamps();

            $table->unique('child_id');
            $table->index(['family_id', 'award_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('award_saving_goals');
    }
};
