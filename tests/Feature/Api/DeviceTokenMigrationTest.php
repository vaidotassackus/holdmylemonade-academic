<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceTokenMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_shared_token_is_kept_only_for_the_most_recent_user(): void
    {
        $family = Family::query()->create(['name' => 'Migration family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $migration = require database_path('migrations/2026_08_03_000001_assign_device_token_to_latest_user.php');

        $migration->down();

        UserDeviceToken::query()->create([
            'user_id' => $parent->id,
            'token' => 'existing-shared-token',
            'platform' => 'ios',
            'last_used_at' => now()->subHour(),
        ]);
        UserDeviceToken::query()->create([
            'user_id' => $kid->id,
            'token' => 'existing-shared-token',
            'platform' => 'ios',
            'last_used_at' => now(),
        ]);

        $migration->up();

        $this->assertDatabaseMissing('user_device_tokens', [
            'user_id' => $parent->id,
            'token' => 'existing-shared-token',
        ]);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $kid->id,
            'token' => 'existing-shared-token',
        ]);
        $this->assertSame(
            1,
            UserDeviceToken::query()->where('token', 'existing-shared-token')->count(),
        );
    }
}
