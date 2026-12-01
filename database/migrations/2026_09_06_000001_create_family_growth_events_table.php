<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_growth_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->string('event', 48);
            $table->string('subject_type', 24);
            $table->unsignedBigInteger('subject_id');
            $table->dateTime('occurred_at');
            $table->string('provenance', 16)->default('live');
            $table->string('platform', 16)->default('unknown');
            $table->string('entry_point', 48)->nullable();
            $table->string('event_key', 64)->unique();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['family_id', 'event', 'occurred_at'], 'growth_family_event_date');
            $table->index(['event', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_growth_events');
    }
};
