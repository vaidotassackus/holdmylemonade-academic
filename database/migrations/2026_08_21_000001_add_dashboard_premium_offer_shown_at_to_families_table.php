<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->timestamp('dashboard_premium_offer_shown_at')
                ->nullable()
                ->after('native_analytics_preference_updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->dropColumn('dashboard_premium_offer_shown_at');
        });
    }
};
