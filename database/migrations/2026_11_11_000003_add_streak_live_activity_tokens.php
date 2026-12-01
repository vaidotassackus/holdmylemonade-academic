<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The token that lets the server start the streak Live Activity on
        // this phone (iOS 17.2+). It belongs to the device, as its push token.
        Schema::table('user_device_tokens', function (Blueprint $table) {
            $table->string('streak_activity_start_token', 512)->nullable()->after('app_version');
        });

        // One row per Live Activity that is on a lock screen right now:
        // the token that updates or ends that one activity.
        Schema::create('live_activity_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_device_token_id')->constrained('user_device_tokens')->cascadeOnDelete();
            $table->string('activity', 40)->default('streak');
            $table->string('token', 512)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_activity_tokens');

        Schema::table('user_device_tokens', function (Blueprint $table) {
            $table->dropColumn('streak_activity_start_token');
        });
    }
};
