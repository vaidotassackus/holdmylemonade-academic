<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A countdown on a parent's lock screen counts a kid's streak, not
        // the phone owner's: this says whose. Null on the kid's own phone.
        Schema::table('live_activity_tokens', function (Blueprint $table) {
            $table->foreignId('subject_user_id')->nullable()->after('activity')->constrained('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('live_activity_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subject_user_id');
        });
    }
};
