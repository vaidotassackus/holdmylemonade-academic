<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table): void {
            $table->boolean('native_analytics_enabled')
                ->default(true)
                ->after('country_inferred_at');
            $table->timestamp('native_analytics_preference_updated_at')
                ->nullable()
                ->after('native_analytics_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table): void {
            $table->dropColumn([
                'native_analytics_enabled',
                'native_analytics_preference_updated_at',
            ]);
        });
    }
};
