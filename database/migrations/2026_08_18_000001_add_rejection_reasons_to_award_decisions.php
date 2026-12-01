<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('award_redemptions', function (Blueprint $table): void {
            $table->string('rejection_reason_code', 32)->nullable()->after('status');
            $table->string('rejection_reason', 280)->nullable()->after('rejection_reason_code');
        });

        Schema::table('award_suggestions', function (Blueprint $table): void {
            $table->string('rejection_reason_code', 32)->nullable()->after('status');
            $table->string('rejection_reason', 280)->nullable()->after('rejection_reason_code');
        });
    }

    public function down(): void
    {
        Schema::table('award_redemptions', function (Blueprint $table): void {
            $table->dropColumn(['rejection_reason_code', 'rejection_reason']);
        });

        Schema::table('award_suggestions', function (Blueprint $table): void {
            $table->dropColumn(['rejection_reason_code', 'rejection_reason']);
        });
    }
};
