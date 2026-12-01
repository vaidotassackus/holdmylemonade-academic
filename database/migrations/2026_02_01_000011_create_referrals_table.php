<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_family_id')->constrained('families')->cascadeOnDelete();
            $table->foreignId('referred_family_id')->constrained('families')->cascadeOnDelete();
            $table->string('referral_code', 24);
            $table->string('status')->default('pending');
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->unique('referred_family_id');
            $table->index(['referrer_family_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};
