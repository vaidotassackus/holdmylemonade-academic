<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Auth\WebviewAuthController;
use App\Models\Family;
use App\Models\Passkey;
use App\Models\User;
use App\Notifications\MagicLoginLinkNotification;
use App\Support\WebAuthn\Base64Url;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The web's magic link, passkey and Google sign-in for the native app: each
 * ends in a Sanctum token that works on the API.
 */
class NativeSignInTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();

        $family = Family::query()->create(['name' => 'Native Family']);
        $this->parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'email' => 'rasa@example.com',
            'onboarding_completed_at' => now(),
        ]);
    }

    public function test_a_magic_link_from_the_app_signs_in_with_a_token_once(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/magic-link', ['email' => 'Rasa@example.com'])
            ->assertStatus(202);

        $query = $this->magicLinkQuery($this->parent);

        $response = $this->postJson('/api/v1/auth/magic-link/consume', ['query' => $query])
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id)
            ->assertJsonPath('is_new_user', false);

        $this->app['auth']->forgetGuards();
        $this->withToken($response->json('token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('id', $this->parent->id);

        // The link works once, like on the web.
        $this->postJson('/api/v1/auth/magic-link/consume', ['query' => $query])
            ->assertStatus(422);
    }

    public function test_a_magic_link_for_a_new_email_creates_the_parent_like_the_web(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/magic-link', ['email' => 'new.parent@example.com'])
            ->assertStatus(202);

        $user = User::where('email', 'new.parent@example.com')->firstOrFail();
        $this->assertSame('parent', $user->role);
        $this->assertNotNull($user->family_id);

        $this->postJson('/api/v1/auth/magic-link/consume', ['query' => $this->magicLinkQuery($user)])
            ->assertOk()
            ->assertJsonPath('is_new_user', true);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_the_old_apps_shortcuts_token_is_traded_for_a_native_one(): void
    {
        $legacy = $this->parent->createToken('app-shortcuts')->plainTextToken;

        $token = $this->withToken($legacy)
            ->postJson('/api/v1/auth/exchange', ['device_name' => 'iPhone'])
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id)
            ->json('token');

        $this->assertNotSame($legacy, $token);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('id', $this->parent->id);

        // A native token is not traded again, and nobody trades without one.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/auth/exchange')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->postJson('/api/v1/auth/exchange')->assertUnauthorized();
    }

    public function test_a_link_opened_in_a_browser_on_the_phone_is_handed_to_the_app(): void
    {
        Notification::fake();
        $appState = str_repeat('s', 43);
        $verifier = str_repeat('v', 43);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->postJson('/api/v1/auth/magic-link', [
            'email' => 'rasa@example.com',
            'native_state' => $appState,
            'native_challenge' => $challenge,
        ])->assertStatus(202);

        // Gmail's own browser, or a tracked link: the page does not sign
        // the browser in, it points back at the app.
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'])
            ->get('/magic-link/consume?'.$this->magicLinkQuery($this->parent))
            ->assertOk()
            ->assertSee('holdmylemonade://magic-link/complete', false)
            ->assertDontSee($verifier);
        $this->assertGuest('web');

        // The address carried nothing; the secret the app kept claims it.
        $this->postJson('/api/v1/auth/handoff', ['app_state' => $appState, 'app_verifier' => str_repeat('w', 43)])
            ->assertNotFound();
        $token = $this->postJson('/api/v1/auth/handoff', ['app_state' => $appState, 'app_verifier' => $verifier])
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id)
            ->json('token');
        $this->assertNotEmpty($token);
        $this->postJson('/api/v1/auth/handoff', ['app_state' => $appState, 'app_verifier' => $verifier])
            ->assertNotFound();

        // The link itself is spent.
        $this->get('/magic-link/consume?'.$this->magicLinkQuery($this->parent))->assertRedirect(route('login'));
    }

    public function test_a_link_opened_in_a_browser_on_an_android_phone_is_handed_to_the_app(): void
    {
        Notification::fake();
        $appState = str_repeat('a', 43);
        $verifier = str_repeat('b', 43);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->postJson('/api/v1/auth/magic-link', [
            'email' => 'rasa@example.com',
            'native_state' => $appState,
            'native_challenge' => $challenge,
        ])->assertStatus(202);

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Linux; Android 16; Pixel 10) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Mobile Safari/537.36'])
            ->get('/magic-link/consume?'.$this->magicLinkQuery($this->parent))
            ->assertOk()
            ->assertSee('holdmylemonade://magic-link/complete', false)
            ->assertDontSee($verifier);
        $this->assertGuest('web');

        $this->postJson('/api/v1/auth/handoff', ['app_state' => $appState, 'app_verifier' => $verifier])
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id);
    }

    public function test_the_same_link_on_a_computer_signs_in_on_the_web(): void
    {
        Notification::fake();
        $verifier = str_repeat('v', 43);

        $this->postJson('/api/v1/auth/magic-link', [
            'email' => 'rasa@example.com',
            'native_state' => str_repeat('s', 43),
            'native_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ])->assertStatus(202);

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/26.0 Safari/605.1.15'])
            ->get('/magic-link/consume?'.$this->magicLinkQuery($this->parent))
            ->assertRedirect();
        $this->assertAuthenticatedAs($this->parent, 'web');
    }

    public function test_the_app_still_consumes_its_link_directly(): void
    {
        Notification::fake();
        $verifier = str_repeat('v', 43);

        $this->postJson('/api/v1/auth/magic-link', [
            'email' => 'rasa@example.com',
            'native_state' => str_repeat('s', 43),
            'native_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ])->assertStatus(202);

        // The Universal Link opened the app: it posts the query as before.
        $this->postJson('/api/v1/auth/magic-link/consume', ['query' => $this->magicLinkQuery($this->parent)])
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id);

        $this->postJson('/api/v1/auth/magic-link', ['email' => 'rasa@example.com', 'native_state' => 'short', 'native_challenge' => 'x'])
            ->assertStatus(422);
    }

    public function test_a_tampered_magic_link_is_refused(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/magic-link', ['email' => 'rasa@example.com']);

        $query = str_replace('rasa%40example.com', 'other%40example.com', $this->magicLinkQuery($this->parent));

        $this->postJson('/api/v1/auth/magic-link/consume', ['query' => $query])
            ->assertStatus(422);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_a_passkey_signs_a_parent_in_with_a_token(): void
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $credentialId = Base64Url::encode(random_bytes(16));
        Passkey::query()->create([
            'user_id' => $this->parent->id,
            'name' => 'iPhone',
            'credential_id' => $credentialId,
            'public_key' => openssl_pkey_get_details($key)['key'],
            'sign_count' => 0,
        ]);

        $options = $this->postJson('/api/v1/auth/passkey/options')
            ->assertOk()
            ->assertJsonStructure(['challenge_id', 'publicKey' => ['challenge', 'rpId']]);

        $assertion = $this->assertion($key, $credentialId, $options->json('publicKey.challenge'));

        $response = $this->postJson('/api/v1/auth/passkey/verify', array_merge($assertion, [
            'challenge_id' => $options->json('challenge_id'),
        ]))
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id);
        $this->assertNotEmpty($response->json('token'));

        // The challenge is single use.
        $this->postJson('/api/v1/auth/passkey/verify', array_merge($assertion, [
            'challenge_id' => $options->json('challenge_id'),
        ]))->assertStatus(422);
    }

    public function test_a_passkey_answer_needs_the_challenge_the_server_issued(): void
    {
        $this->postJson('/api/v1/auth/passkey/options')->assertOk();

        $this->postJson('/api/v1/auth/passkey/verify', [
            'challenge_id' => str_repeat('x', 48),
            'credential_id' => Base64Url::encode('unknown'),
            'client_data_json' => Base64Url::encode('{}'),
            'authenticator_data' => Base64Url::encode('x'),
            'signature' => Base64Url::encode('x'),
        ])->assertStatus(422);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_on_ios_hands_the_app_a_token_for_its_verifier_only(): void
    {
        $appState = str_repeat('g', 43);
        $verifier = str_repeat('v', 43);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $handoffs = app(WebviewAuthController::class);
        $this->assertTrue($handoffs->reservePendingTransfer($appState, $challenge));
        $this->assertTrue($handoffs->storePendingTransfer(
            $appState,
            $handoffs->issueToken((int) $this->parent->id, $appState),
            '/app',
            $challenge
        ));

        $this->postJson('/api/v1/auth/handoff', ['app_state' => $appState, 'app_verifier' => str_repeat('w', 43)])
            ->assertNotFound();

        // A wrong verifier does not burn the slot; the right one claims it once.
        $this->postJson('/api/v1/auth/handoff', ['app_state' => $appState, 'app_verifier' => $verifier])
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id);

        $this->postJson('/api/v1/auth/handoff', ['app_state' => $appState, 'app_verifier' => $verifier])
            ->assertNotFound();
    }

    private function magicLinkQuery(User $user): string
    {
        $link = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$link) {
            $link = $notification->magicLink;

            return true;
        });

        return (string) parse_url((string) $link, PHP_URL_QUERY);
    }

    /**
     * What iOS sends for a passkey: authenticator data for this RP, client
     * data with the challenge, and an ES256 signature over both.
     */
    private function assertion(\OpenSSLAsymmetricKey $key, string $credentialId, string $challenge): array
    {
        $origin = collect(config('passkeys.allowed_origins'))->first();
        $clientDataJson = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $challenge,
            'origin' => $origin,
        ]);
        $authenticatorData = hash('sha256', (string) config('passkeys.rp_id'), true)
            .chr(0x05)
            .pack('N', 1);
        openssl_sign($authenticatorData.hash('sha256', $clientDataJson, true), $signature, $key, OPENSSL_ALGO_SHA256);

        return [
            'credential_id' => $credentialId,
            'client_data_json' => Base64Url::encode($clientDataJson),
            'authenticator_data' => Base64Url::encode($authenticatorData),
            'signature' => Base64Url::encode($signature),
        ];
    }
}
