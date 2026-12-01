<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('timezone', 64)->nullable()->after('last_locale');
            $table->timestamp('last_streak_reminder_at')->nullable()->after('timezone');
        });

        Schema::table('goals', function (Blueprint $table) {
            $table->timestamp('deadline_reminder_sent_at')->nullable()->after('deadline_at');
        });
    }

    public function down(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            $table->dropColumn('deadline_reminder_sent_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_streak_reminder_at');
            $table->dropColumn('timezone');
        });
    }
};
