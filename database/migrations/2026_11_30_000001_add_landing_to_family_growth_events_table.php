<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('family_growth_events', function (Blueprint $table) {
            if (! Schema::hasColumn('family_growth_events', 'landing_type')) {
                $table->string('landing_type', 24)->nullable()->after('entry_point');
            }
            if (! Schema::hasColumn('family_growth_events', 'landing_path')) {
                $table->string('landing_path', 160)->nullable()->after('landing_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('family_growth_events', function (Blueprint $table) {
            foreach (['landing_path', 'landing_type'] as $column) {
                if (Schema::hasColumn('family_growth_events', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
