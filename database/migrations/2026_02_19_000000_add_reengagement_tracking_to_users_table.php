<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'last_reengagement_sent_at')) {
                $table->timestamp('last_reengagement_sent_at')->nullable();
            }

            if (! Schema::hasColumn('users', 'last_reengagement_activity_date')) {
                $table->date('last_reengagement_activity_date')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'last_reengagement_activity_date')) {
                $table->dropColumn('last_reengagement_activity_date');
            }

            if (Schema::hasColumn('users', 'last_reengagement_sent_at')) {
                $table->dropColumn('last_reengagement_sent_at');
            }
        });
    }
};
