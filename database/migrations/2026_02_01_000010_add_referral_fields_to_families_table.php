<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            if (! Schema::hasColumn('families', 'referral_code')) {
                $table->string('referral_code', 24)->nullable()->unique()->after('name');
            }
            if (! Schema::hasColumn('families', 'last_referral_rewarded_at')) {
                $table->timestamp('last_referral_rewarded_at')->nullable()->after('referral_code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table) {
            if (Schema::hasColumn('families', 'last_referral_rewarded_at')) {
                $table->dropColumn('last_referral_rewarded_at');
            }
            if (Schema::hasColumn('families', 'referral_code')) {
                $table->dropUnique(['referral_code']);
                $table->dropColumn('referral_code');
            }
        });
    }
};
