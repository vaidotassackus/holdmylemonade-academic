<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('premium_subscriptions', function (Blueprint $table) {
            $table->timestamp('admin_notification_sent_at')->nullable()->after('canceled_at');
        });

        DB::table('premium_subscriptions')
            ->whereIn('provider', ['stripe', 'revenuecat'])
            ->update(['admin_notification_sent_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('premium_subscriptions', function (Blueprint $table) {
            $table->dropColumn('admin_notification_sent_at');
        });
    }
};
