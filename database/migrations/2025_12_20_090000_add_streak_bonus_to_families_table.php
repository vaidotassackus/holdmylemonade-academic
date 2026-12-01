<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            if (! Schema::hasColumn('families', 'streak_bonus_enabled')) {
                $table->boolean('streak_bonus_enabled')->default(false)->after('is_premium');
            }
            if (! Schema::hasColumn('families', 'streak_bonus_type')) {
                $table->string('streak_bonus_type')->default('percent')->after('streak_bonus_enabled');
            }
            if (! Schema::hasColumn('families', 'streak_bonus_value')) {
                $table->unsignedInteger('streak_bonus_value')->default(10)->after('streak_bonus_type');
            }
            if (! Schema::hasColumn('families', 'streak_bonus_milestone')) {
                $table->unsignedInteger('streak_bonus_milestone')->default(7)->after('streak_bonus_value');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $columns = [
                'streak_bonus_enabled',
                'streak_bonus_type',
                'streak_bonus_value',
                'streak_bonus_milestone',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('families', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
