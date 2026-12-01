<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateTokens = DB::table('user_device_tokens')
            ->select('token')
            ->groupBy('token')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('token')
            ->pluck('token');

        foreach ($duplicateTokens as $token) {
            $latestId = DB::table('user_device_tokens')
                ->where('token', $token)
                ->orderByRaw('COALESCE(last_used_at, updated_at, created_at) DESC')
                ->orderByDesc('id')
                ->value('id');

            DB::table('user_device_tokens')
                ->where('token', $token)
                ->where('id', '!=', $latestId)
                ->delete();
        }

        Schema::table('user_device_tokens', function (Blueprint $table): void {
            $table->index('user_id', 'user_device_tokens_user_id_index');
        });

        Schema::table('user_device_tokens', function (Blueprint $table): void {
            $table->dropUnique('user_device_tokens_user_token_unique');
            $table->dropIndex('user_device_tokens_token_index');
            $table->unique('token');
        });
    }

    public function down(): void
    {
        Schema::table('user_device_tokens', function (Blueprint $table): void {
            $table->dropUnique('user_device_tokens_token_unique');
            $table->unique(['user_id', 'token'], 'user_device_tokens_user_token_unique');
            $table->index('token', 'user_device_tokens_token_index');
        });

        Schema::table('user_device_tokens', function (Blueprint $table): void {
            $table->dropIndex('user_device_tokens_user_id_index');
        });
    }
};
