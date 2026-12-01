<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'last_seen_at')) {
                $table->timestamp('last_seen_at')->nullable()->index()->after('remember_token');
            }
        });

        $this->backfillFromSessions();
        $this->backfillFromDeviceTokens();
        $this->backfillFromPersonalAccessTokens();
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'last_seen_at')) {
                $table->dropColumn('last_seen_at');
            }
        });
    }

    private function backfillFromSessions(): void
    {
        if (! Schema::hasTable('sessions')) {
            return;
        }

        DB::table('sessions')
            ->select('user_id', DB::raw('MAX(last_activity) as last_activity'))
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->orderBy('user_id')
            ->chunk(500, function ($rows): void {
                foreach ($rows as $row) {
                    if (! $row->user_id || ! $row->last_activity) {
                        continue;
                    }

                    $seenAt = now()->setTimestamp((int) $row->last_activity);
                    $this->touchUserIfNewer((int) $row->user_id, $seenAt);
                }
            });
    }

    private function backfillFromDeviceTokens(): void
    {
        if (! Schema::hasTable('user_device_tokens')) {
            return;
        }

        DB::table('user_device_tokens')
            ->select('user_id', DB::raw('MAX(last_used_at) as last_used_at'))
            ->whereNotNull('user_id')
            ->whereNotNull('last_used_at')
            ->groupBy('user_id')
            ->orderBy('user_id')
            ->chunk(500, function ($rows): void {
                foreach ($rows as $row) {
                    $this->touchUserIfNewer((int) $row->user_id, $row->last_used_at);
                }
            });
    }

    private function backfillFromPersonalAccessTokens(): void
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            return;
        }

        DB::table('personal_access_tokens')
            ->select('tokenable_id', DB::raw('MAX(last_used_at) as last_used_at'))
            ->where('tokenable_type', User::class)
            ->whereNotNull('last_used_at')
            ->groupBy('tokenable_id')
            ->orderBy('tokenable_id')
            ->chunk(500, function ($rows): void {
                foreach ($rows as $row) {
                    $this->touchUserIfNewer((int) $row->tokenable_id, $row->last_used_at);
                }
            });
    }

    private function touchUserIfNewer(int $userId, mixed $seenAt): void
    {
        DB::table('users')
            ->where('id', $userId)
            ->where(function ($query) use ($seenAt): void {
                $query->whereNull('last_seen_at')
                    ->orWhere('last_seen_at', '<', $seenAt);
            })
            ->update(['last_seen_at' => $seenAt]);
    }
};
