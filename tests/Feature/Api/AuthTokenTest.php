<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\DeviceTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_login_issues_token_and_registers_device(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => $user->email,
            'password' => 'password',
            'device_token' => 'fcm-123',
            'device_platform' => 'ios',
            'device_id' => 'device-abc',
            'app_version' => '1.2.3',
        ]);

        $response->assertOk()->assertJsonStructure(['token', 'user']);

        $this->assertDatabaseHas('user_device_tokens', [
            'token' => 'fcm-123',
            'user_id' => $user->id,
            'platform' => 'ios',
            'device_id' => 'device-abc',
            'app_version' => '1.2.3',
        ]);
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $user->id,
            'source' => 'app',
        ]);
    }

    public function test_web_session_can_register_device_token(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/device-tokens', [
                'token' => 'web-fcm-123',
                'platform' => 'ios',
                'device_id' => 'web-device-abc',
                'app_version' => '1.2.4',
                'timezone' => 'Europe/Vilnius',
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('user_device_tokens', [
            'token' => 'web-fcm-123',
            'user_id' => $user->id,
            'platform' => 'ios',
            'device_id' => 'web-device-abc',
            'app_version' => '1.2.4',
        ]);

        $this->assertSame('Europe/Vilnius', $user->refresh()->timezone);
    }

    public function test_device_token_last_used_at_is_touched_on_api_calls(): void
    {
        $user = User::factory()->create();
        $deviceToken = UserDeviceToken::create([
            'user_id' => $user->id,
            'token' => 'fcm-456',
            'platform' => 'android',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/user', ['X-Device-Token' => 'fcm-456'])
            ->assertOk();

        $deviceToken->refresh();

        $this->assertNotNull($deviceToken->last_used_at);
    }

    public function test_latest_family_member_login_takes_over_the_device_token(): void
    {
        $family = Family::query()->create(['name' => 'Shared device family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $device = [
            'device_token' => 'shared-family-token',
            'device_platform' => 'ios',
            'device_id' => 'shared-device',
            'app_version' => '1.0.17',
        ];

        $this->postJson('/api/v1/auth/login', array_merge($device, [
            'login' => $parent->email,
            'password' => 'password',
        ]))->assertOk();

        $this->postJson('/api/v1/auth/login', array_merge($device, [
            'login' => $kid->email,
            'password' => 'password',
        ]))->assertOk();

        $this->assertDatabaseMissing('user_device_tokens', [
            'user_id' => $parent->id,
            'token' => 'shared-family-token',
        ]);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $kid->id,
            'token' => 'shared-family-token',
        ]);
        $this->assertSame(
            1,
            UserDeviceToken::query()->where('token', 'shared-family-token')->count()
        );

        $this->postJson('/api/v1/auth/login', array_merge($device, [
            'login' => $parent->email,
            'password' => 'password',
        ]))->assertOk();

        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $parent->id,
            'token' => 'shared-family-token',
        ]);
        $this->assertDatabaseMissing('user_device_tokens', [
            'user_id' => $kid->id,
            'token' => 'shared-family-token',
        ]);
    }

    public function test_device_token_is_removed_from_users_in_another_family(): void
    {
        $firstFamily = Family::query()->create(['name' => 'First family']);
        $secondFamily = Family::query()->create(['name' => 'Second family']);
        $firstParent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $firstFamily->id,
        ]);
        $secondParent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $secondFamily->id,
        ]);

        $payload = [
            'token' => 'transferred-token',
            'platform' => 'android',
        ];

        $this->actingAs($firstParent)
            ->postJson('/device-tokens', $payload)
            ->assertOk();

        $this->actingAs($secondParent)
            ->postJson('/device-tokens', $payload)
            ->assertOk();

        $this->assertDatabaseMissing('user_device_tokens', [
            'user_id' => $firstParent->id,
            'token' => 'transferred-token',
        ]);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $secondParent->id,
            'token' => 'transferred-token',
        ]);
    }

    public function test_api_activity_from_an_old_session_does_not_take_over_the_device_token(): void
    {
        $family = Family::query()->create(['name' => 'Touch token family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        app(DeviceTokenService::class)->register($kid, [
            'token' => 'shared-touch-token',
            'platform' => 'ios',
        ]);

        Sanctum::actingAs($parent);

        $this->getJson('/api/v1/user', ['X-Device-Token' => 'shared-touch-token'])
            ->assertOk();

        $this->assertDatabaseMissing('user_device_tokens', [
            'user_id' => $parent->id,
            'token' => 'shared-touch-token',
        ]);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $kid->id,
            'token' => 'shared-touch-token',
        ]);
    }

    public function test_logout_removes_the_active_device_token_without_reactivating_the_previous_user(): void
    {
        $family = Family::query()->create(['name' => 'Shared logout family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $service = app(DeviceTokenService::class);
        $service->register($parent, [
            'token' => 'shared-logout-token',
            'platform' => 'android',
        ]);
        $service->register($kid, [
            'token' => 'shared-logout-token',
            'platform' => 'android',
        ]);

        $accessToken = $kid->createToken('shared-device')->plainTextToken;

        $this->withToken($accessToken)
            ->postJson('/api/v1/auth/logout', [
                'device_token' => 'shared-logout-token',
            ])
            ->assertOk();

        $this->assertDatabaseMissing('user_device_tokens', [
            'user_id' => $parent->id,
            'token' => 'shared-logout-token',
        ]);
        $this->assertDatabaseMissing('user_device_tokens', [
            'user_id' => $kid->id,
            'token' => 'shared-logout-token',
        ]);
    }
}
