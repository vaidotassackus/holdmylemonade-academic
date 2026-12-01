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
        Schema::table('goals', function (Blueprint $t) {
            if (! Schema::hasColumn('goals', 'target_lemo')) {
                $t->unsignedInteger('target_lemo')->default(0)->after('description');
            }
            if (! Schema::hasColumn('goals', 'progress_lemo')) {
                $t->unsignedInteger('progress_lemo')->default(0)->after('target_lemo');
            }
            if (! Schema::hasColumn('goals', 'status')) {
                $t->enum('status', ['pending', 'active', 'completed'])->default('pending')->after('progress_lemo');
            }
            if (! Schema::hasColumn('goals', 'created_by')) {
                $t->foreignId('created_by')->nullable()->after('status')->constrained('users');
            }
            if (! Schema::hasColumn('goals', 'approved_by')) {
                $t->foreignId('approved_by')->nullable()->after('created_by')->constrained('users');
            }
            if (! Schema::hasColumn('goals', 'approved_at')) {
                $t->timestamp('approved_at')->nullable()->after('approved_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('goals', function (Blueprint $t) {
            foreach (['approved_at', 'approved_by', 'created_by', 'status', 'progress_lemo', 'target_lemo'] as $c) {
                if (Schema::hasColumn('goals', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
