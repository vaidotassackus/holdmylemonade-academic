<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Sign in with Apple for the native app: the identity token is checked
 * against Apple's published keys, for this app and for this one sign-in.
 */
class NativeAppleSignInTest extends TestCase
{
    use RefreshDatabase;

    private const KEY_ID = 'TESTKEY1';

    private const NONCE = 'a-raw-nonce-made-by-the-app-0123456789';

    private \OpenSSLAsymmetricKey $appleKey;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Notification::fake();
        config(['services.apple.client_ids' => ['com.holdmylemonade.app']]);

        $this->appleKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        Http::fake([
            'appleid.apple.com/auth/keys' => Http::response(['keys' => [$this->jwk($this->appleKey, self::KEY_ID)]]),
        ]);
    }

    public function test_a_new_email_starts_a_family_with_the_name_apple_gave(): void
    {
        $response = $this->postJson('/api/v1/auth/apple', [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-1', 'email' => 'Ieva@Example.com']),
            'nonce' => self::NONCE,
            'name' => 'Ieva Petraitė',
            'device_name' => 'iPhone',
        ])->assertOk()
            ->assertJsonPath('is_new_user', true)
            ->assertJsonPath('user.name', 'Ieva Petraitė')
            ->assertJsonStructure(['token', 'user' => ['id', 'family']]);

        $user = User::where('email', 'ieva@example.com')->sole();
        $this->assertSame('apple-user-1', $user->apple_id);
        $this->assertSame('parent', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->needsOnboarding());

        $member = FamilyMember::where('user_id', $user->id)->sole();
        $this->assertTrue((bool) $member->is_primary);
        $this->assertSame((int) $user->family_id, (int) $member->family_id);
        $this->assertNotNull(Family::find($user->family_id)?->referral_code);

        $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk();
    }

    public function test_the_same_apple_id_signs_in_again_without_a_name_or_a_new_family(): void
    {
        $first = [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-2', 'email' => 'tomas@example.com']),
            'nonce' => self::NONCE,
            'name' => 'Tomas',
        ];
        $this->postJson('/api/v1/auth/apple', $first)->assertOk()->assertJsonPath('is_new_user', true);

        // Later Apple may hand out another relay address; the id decides.
        $this->postJson('/api/v1/auth/apple', [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-2', 'email' => 'other@privaterelay.appleid.com']),
            'nonce' => self::NONCE,
        ])->assertOk()
            ->assertJsonPath('is_new_user', false)
            ->assertJsonPath('user.name', 'Tomas');

        $this->assertSame(1, User::where('role', 'parent')->count());
    }

    public function test_an_existing_account_with_that_email_is_linked(): void
    {
        $family = Family::query()->create(['name' => 'Linked Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'email' => 'rasa@example.com',
            'name' => 'Rasa',
        ]);

        $this->postJson('/api/v1/auth/apple', [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-3', 'email' => 'rasa@example.com']),
            'nonce' => self::NONCE,
            'name' => 'Somebody Else',
        ])->assertOk()
            ->assertJsonPath('is_new_user', false)
            ->assertJsonPath('user.id', $parent->id)
            ->assertJsonPath('user.name', 'Rasa');

        $this->assertSame('apple-user-3', $parent->fresh()->apple_id);
    }

    public function test_a_hidden_email_without_a_name_gets_a_plain_name(): void
    {
        $this->postJson('/api/v1/auth/apple', [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-4', 'email' => 'x7k2p9@privaterelay.appleid.com']),
            'nonce' => self::NONCE,
        ], ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('user.name', 'Parent');
    }

    public function test_tokens_that_are_not_for_this_sign_in_are_refused(): void
    {
        $claims = ['sub' => 'apple-user-5', 'email' => 'mallory@example.com'];
        $otherKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);

        $refused = [
            'another app' => $this->identityToken($claims + ['aud' => 'com.example.other']),
            'another issuer' => $this->identityToken($claims + ['iss' => 'https://evil.example']),
            'expired' => $this->identityToken($claims + ['exp' => now()->subHour()->timestamp]),
            'another nonce' => $this->identityToken($claims + ['nonce' => hash('sha256', 'some other nonce value')]),
            'no nonce' => $this->identityToken($claims + ['nonce' => null]),
            'not signed by Apple' => $this->identityToken($claims, $otherKey),
            'unknown key id' => $this->identityToken($claims, $otherKey, 'ROTATED'),
            'not a token' => 'not.a.token',
        ];

        foreach ($refused as $case => $token) {
            $this->postJson('/api/v1/auth/apple', ['identity_token' => $token, 'nonce' => self::NONCE])
                ->assertStatus(422, $case);
        }

        $this->assertSame(0, User::count());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_an_unverified_or_missing_email_cannot_start_or_take_an_account(): void
    {
        $family = Family::query()->create(['name' => 'Safe Family']);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id, 'email' => 'victim@example.com']);

        $this->postJson('/api/v1/auth/apple', [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-6', 'email' => 'victim@example.com', 'email_verified' => 'false']),
            'nonce' => self::NONCE,
        ])->assertStatus(422);

        $this->postJson('/api/v1/auth/apple', [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-7', 'email' => null]),
            'nonce' => self::NONCE,
        ])->assertStatus(422);

        $this->assertNull($parent->fresh()->apple_id);
        $this->assertSame(1, User::count());
    }

    public function test_a_rotated_apple_key_is_fetched_once(): void
    {
        $this->postJson('/api/v1/auth/apple', [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-8', 'email' => 'first@example.com']),
            'nonce' => self::NONCE,
        ])->assertOk();

        // Apple publishes a new key; the cached set does not have it yet.
        $newKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            'appleid.apple.com/auth/keys' => Http::response(['keys' => [$this->jwk($newKey, 'ROTATED')]]),
        ]);

        $this->postJson('/api/v1/auth/apple', [
            'identity_token' => $this->identityToken(['sub' => 'apple-user-9', 'email' => 'second@example.com'], $newKey, 'ROTATED'),
            'nonce' => self::NONCE,
        ])->assertOk()->assertJsonPath('is_new_user', true);
    }

    /**
     * An identity token as Apple signs it. Null removes a claim.
     *
     * @param  array<string, mixed>  $claims
     */
    private function identityToken(array $claims, ?\OpenSSLAsymmetricKey $key = null, string $keyId = self::KEY_ID): string
    {
        $payload = array_filter(array_merge([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.holdmylemonade.app',
            'iat' => now()->timestamp,
            'exp' => now()->addMinutes(10)->timestamp,
            'nonce' => hash('sha256', self::NONCE),
            'email_verified' => 'true',
        ], $claims), fn ($value) => $value !== null);

        return JWT::encode($payload, $key ?? $this->appleKey, 'RS256', $keyId);
    }

    /**
     * @return array<string, string>
     */
    private function jwk(\OpenSSLAsymmetricKey $key, string $keyId): array
    {
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $encode = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

        return [
            'kty' => 'RSA',
            'kid' => $keyId,
            'use' => 'sig',
            'alg' => 'RS256',
            'n' => $encode($rsa['n']),
            'e' => $encode($rsa['e']),
        ];
    }
}
