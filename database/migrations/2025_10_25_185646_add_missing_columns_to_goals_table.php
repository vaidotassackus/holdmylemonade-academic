<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goals', function (Blueprint $t) {
            if (! Schema::hasColumn('goals', 'family_id')) {
                $t->foreignId('family_id')->after('id')->constrained()->cascadeOnDelete();
            }
            if (! Schema::hasColumn('goals', 'child_id')) {
                $t->foreignId('child_id')->after('family_id')->constrained('users')->cascadeOnDelete();
            }
            if (! Schema::hasColumn('goals', 'title')) {
                $t->string('title')->after('child_id');
            }
            if (! Schema::hasColumn('goals', 'description')) {
                $t->text('description')->nullable()->after('title');
            }
            if (! Schema::hasColumn('goals', 'target_lemo')) {
                $t->unsignedInteger('target_lemo')->after('description');
            }
            if (! Schema::hasColumn('goals', 'progress_lemo')) {
                $t->unsignedInteger('progress_lemo')->default(0)->after('target_lemo');
            }
            if (! Schema::hasColumn('goals', 'status')) {
                $t->enum('status', ['pending', 'active', 'completed'])->default('pending')->after('progress_lemo');
            }
            if (! Schema::hasColumn('goals', 'created_by')) {
                $t->foreignId('created_by')->after('status')->constrained('users');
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
            // paprastumo dėlei nieko neatšaukinėjam (nebent nori griežtai išimti).
        });
    }
};
