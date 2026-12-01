<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
        });

        $emails = [];
        foreach (['', '-lt', '-de'] as $suffix) {
            $emails[] = "demo-parent{$suffix}@holdmylemonade.com";
            $emails[] = "demo-mother{$suffix}@holdmylemonade.com";
            $emails[] = $suffix === '' ? 'demo@holdmylemonade.com' : "demo{$suffix}@holdmylemonade.com";
        }

        $familyIds = DB::table('users')->whereIn('email', $emails)->whereNotNull('family_id')->pluck('family_id')
            ->merge(DB::table('premium_subscriptions')->where('provider', 'demo')->pluck('family_id'))
            ->unique();

        DB::table('families')->whereIn('id', $familyIds)->update(['is_demo' => true]);
        $userIds = DB::table('users')->whereIn('family_id', $familyIds)->pluck('id');
        foreach ($userIds as $id) {
            DB::table('users')->where('id', $id)->update([
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,
            ]);
        }
        DB::table('personal_access_tokens')->where('tokenable_type', App\Models\User::class)
            ->whereIn('tokenable_id', $userIds)->delete();
    }

    public function down(): void
    {
        // Revoked credentials are deliberately not restored by rollback.
        Schema::table('families', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
    }
};
