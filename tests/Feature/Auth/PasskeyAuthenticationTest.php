<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasskeyAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_request_passkey_login_options(): void
    {
        $response = $this->post('/auth/passkey/login/options');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'publicKey' => [
                    'challenge',
                    'rpId',
                    'timeout',
                    'userVerification',
                ],
            ]);
    }

    public function test_parents_can_request_passkey_registration_options(): void
    {
        $user = User::factory()->create([
            'role' => 'parent',
            'onboarding_completed_at' => now(),
        ]);

        $response = $this
            ->actingAs($user)
            ->post('/settings/passkeys/register/options');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'publicKey' => [
                    'challenge',
                    'rp',
                    'user',
                    'pubKeyCredParams',
                ],
            ]);
    }

    public function test_kids_cannot_request_passkey_registration_options(): void
    {
        $user = User::factory()->create([
            'role' => 'kid',
        ]);

        $response = $this
            ->actingAs($user)
            ->post('/settings/passkeys/register/options');

        $response->assertForbidden();
    }
}
