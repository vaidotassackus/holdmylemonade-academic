<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->index('avatar_path', 'users_avatar_path_index'));
        Schema::table('submissions', fn (Blueprint $table) => $table->index('evidence_path', 'submissions_evidence_path_index'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex('users_avatar_path_index'));
        Schema::table('submissions', fn (Blueprint $table) => $table->dropIndex('submissions_evidence_path_index'));
    }
};
