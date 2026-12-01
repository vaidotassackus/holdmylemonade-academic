<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_device_tokens', function (Blueprint $table): void {
            $table->dropUnique('user_device_tokens_token_unique');
            $table->unique(['user_id', 'token'], 'user_device_tokens_user_token_unique');
            $table->index('token', 'user_device_tokens_token_index');
        });
    }

    public function down(): void
    {
        Schema::table('user_device_tokens', function (Blueprint $table): void {
            $table->dropUnique('user_device_tokens_user_token_unique');
            $table->dropIndex('user_device_tokens_token_index');
            $table->unique('token');
        });
    }
};
