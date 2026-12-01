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
            $table->timestamp('admin_cancellation_notification_sent_at')
                ->nullable()
                ->after('admin_notification_sent_at');
            $table->timestamp('admin_ended_notification_sent_at')
                ->nullable()
                ->after('admin_cancellation_notification_sent_at');
        });

        $now = now();

        DB::table('premium_subscriptions')
            ->whereIn('provider', ['stripe', 'revenuecat'])
            ->where(function ($query) use ($now) {
                $query->whereNotIn('status', ['active', 'trialing'])
                    ->orWhere('ends_at', '<=', $now)
                    ->orWhere('trial_ends_at', '<=', $now);
            })
            ->update(['admin_ended_notification_sent_at' => $now]);

        DB::table('premium_subscriptions')
            ->where('provider', 'stripe')
            ->whereIn('status', ['active', 'trialing'])
            ->where('ends_at', '>', $now)
            ->update(['admin_cancellation_notification_sent_at' => $now]);

        DB::table('premium_subscriptions')
            ->where('provider', 'revenuecat')
            ->where('metadata->event_type', 'CANCELLATION')
            ->update(['admin_cancellation_notification_sent_at' => $now]);
    }

    public function down(): void
    {
        Schema::table('premium_subscriptions', function (Blueprint $table) {
            $table->dropColumn([
                'admin_cancellation_notification_sent_at',
                'admin_ended_notification_sent_at',
            ]);
        });
    }
};
