<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_moment_impressions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->string('audience_key', 64);
            $table->string('moment_type', 32);
            $table->string('subject_key', 120);
            $table->char('fingerprint', 64)->unique();
            $table->timestamp('shown_at');
            $table->timestamps();

            $table->index(
                ['family_id', 'audience_key', 'moment_type', 'shown_at'],
                'product_moment_recent_lookup',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_moment_impressions');
    }
};
