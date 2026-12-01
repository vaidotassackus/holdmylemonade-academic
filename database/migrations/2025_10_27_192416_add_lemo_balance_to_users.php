<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function ($t) {
            $t->unsignedInteger('lemo_balance')->default(0)->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function ($t) {
            $t->dropColumn('lemo_balance');
        });
    }
};
