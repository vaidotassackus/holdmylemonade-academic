<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A photo a kid attaches to a finished goal (native app). The file is
     * private media; the index serves the lookup that guards its URL.
     */
    public function up(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            $table->string('proof_path')->nullable()->after('completed_at');
            $table->index('proof_path', 'goals_proof_path_index');
        });
    }

    public function down(): void
    {
        Schema::table('goals', function (Blueprint $table) {
            $table->dropIndex('goals_proof_path_index');
            $table->dropColumn('proof_path');
        });
    }
};
