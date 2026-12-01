<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Mark all existing users as having completed onboarding
        // This prevents the onboarding flow from showing to users who registered before this feature
        DB::table('users')
            ->whereNull('onboarding_completed_at')
            ->whereNull('onboarding_skipped_at')
            ->update([
                'onboarding_completed_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Optionally reset onboarding_completed_at for users who had it set by this migration
        // We cannot reliably identify which users were updated by this migration,
        // so we leave this empty to avoid data loss
    }
};
