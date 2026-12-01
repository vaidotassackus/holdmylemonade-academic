<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\WebviewAuthController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class WebviewOAuthCompletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_state_bound_ios_callback_uses_an_opaque_constant_completion_signal(): void
    {
        $appState = str_repeat('a', 43);
        $appVerifier = str_repeat('v', 43);
        $appChallenge = $this->challengeForVerifier($appVerifier);
        $next = '/app?hml_source=ios_app';
        $oauthState = $this->startNativeOAuth('ios', $appState, $next, $appChallenge);
        session()->put('oauth_app_redirect', 'https://evilholdmylemonade.com/capture');

        $user = User::factory()->create(['google_id' => 'ios-google-id']);
        $this->mockGoogleUser($user, 'ios-google-id');

        $response = $this->get(route('auth.google.callback', [
            'code' => 'valid-code',
            'state' => $oauthState,
        ]));

        $this->assertAuthenticatedAs($user);
        $response->assertOk();
        $response->assertViewIs('auth.ios-oauth-complete');
        $response->assertViewHas('completionUrl', 'holdmylemonade://oauth-complete');
        $response->assertHeaderMissing('Location');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $response->assertSee('window.location.replace("holdmylemonade://oauth-complete")', false);
        $response->assertSee('href="holdmylemonade://oauth-complete"', false);
        $nonce = $response->viewData('nonce');
        $this->assertNotEmpty($nonce);
        $this->assertStringContainsString("script-src 'nonce-{$nonce}'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        $response->assertSee('nonce="'.$nonce.'"', false);
        foreach ([$appState, $appVerifier, $appChallenge, $oauthState, 'valid-code'] as $secret) {
            $response->assertDontSee($secret, false);
        }

        $pending = Cache::get($this->pendingKey($appState));
        $this->assertIsArray($pending);
        $this->assertIsString($pending['token'] ?? null);
        $response->assertDontSee($pending['token'], false);
        $this->assertSame($next, $pending['next'] ?? null);
        $this->assertSame($appChallenge, $pending['challenge'] ?? null);
    }

    public function test_state_bound_android_callback_still_redirects_through_https_bridge(): void
    {
        $appState = str_repeat('b', 43);
        $next = '/app?hml_source=android_app';
        $oauthState = $this->startNativeOAuth('android', $appState, $next);

        $user = User::factory()->create(['google_id' => 'android-google-id']);
        $this->mockGoogleUser($user, 'android-google-id');

        $response = $this->get(route('auth.google.callback', [
            'code' => 'valid-code',
            'state' => $oauthState,
        ]));

        $this->assertAuthenticatedAs($user);
        $location = (string) $response->headers->get('Location');
        $this->assertSame('/auth/webview/bridge', parse_url($location, PHP_URL_PATH));
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame($appState, $query['app_state'] ?? null);
        $this->assertSame($next, $query['next'] ?? null);
        $this->assertNotEmpty($query['token'] ?? null);
        $this->assertStringNotContainsString('holdmylemonade://', $location);
        $this->assertNull(Cache::get($this->pendingKey($appState)));
    }

    public function test_native_android_callback_with_a_challenge_uses_the_completion_signal(): void
    {
        $appState = str_repeat('n', 43);
        $appVerifier = str_repeat('w', 43);
        $appChallenge = $this->challengeForVerifier($appVerifier);
        $oauthState = $this->startNativeOAuth('android', $appState, '', $appChallenge);

        $user = User::factory()->create(['google_id' => 'native-android-google-id']);
        $this->mockGoogleUser($user, 'native-android-google-id');

        $response = $this->get(route('auth.google.callback', [
            'code' => 'valid-code',
            'state' => $oauthState,
        ]));

        $response->assertOk();
        $response->assertViewIs('auth.ios-oauth-complete');
        $response->assertViewHas('completionUrl', 'holdmylemonade://oauth-complete');
        $response->assertHeaderMissing('Location');
        foreach ([$appState, $appVerifier, $appChallenge, $oauthState] as $secret) {
            $response->assertDontSee($secret, false);
        }

        $pending = Cache::get($this->pendingKey($appState));
        $this->assertIsArray($pending);
        $this->assertSame($appChallenge, $pending['challenge'] ?? null);

        // Only the app that holds the verifier gets the token.
        $this->postJson('/api/v1/auth/handoff', [
            'app_state' => $appState,
            'app_verifier' => str_repeat('x', 43),
        ])->assertNotFound();
        $this->postJson('/api/v1/auth/handoff', [
            'app_state' => $appState,
            'app_verifier' => $appVerifier,
        ])->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_ios_oauth_state_signs_challenge_and_rejects_session_tampering(): void
    {
        $appState = str_repeat('j', 43);
        $appChallenge = $this->challengeForVerifier(str_repeat('k', 43));
        $oauthState = $this->startNativeOAuth(
            'ios',
            $appState,
            '/app?hml_source=ios_app',
            $appChallenge
        );

        [$payloadPart] = explode('.', $oauthState, 2);
        $payload = json_decode($this->base64UrlDecode($payloadPart), true);
        $this->assertSame($appState, $payload['app_state'] ?? null);
        $this->assertSame($appChallenge, $payload['app_challenge'] ?? null);

        session()->put(
            'oauth_app_challenge',
            $this->challengeForVerifier(str_repeat('l', 43))
        );

        $response = $this->get(route('auth.google.callback', [
            'code' => 'must-not-reach-socialite',
            'state' => $oauthState,
        ]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertFalse(session()->has('oauth_app_challenge'));
    }

    public function test_legacy_ios_state_without_challenge_temporarily_uses_https_bridge(): void
    {
        $appState = str_repeat('m', 43);
        $oauthState = $this->startNativeOAuth(
            'ios',
            $appState,
            '/app?hml_source=ios_app'
        );
        $user = User::factory()->create(['google_id' => 'legacy-ios-google-id']);
        $this->mockGoogleUser($user, 'legacy-ios-google-id');

        $response = $this->get(route('auth.google.callback', [
            'code' => 'valid-code',
            'state' => $oauthState,
        ]));

        $this->assertAuthenticatedAs($user);
        $location = (string) $response->headers->get('Location');
        $this->assertSame('/auth/webview/bridge', parse_url($location, PHP_URL_PATH));
        $this->assertStringNotContainsString('holdmylemonade://oauth-complete', $location);
        $this->assertNull(Cache::get($this->pendingKey($appState)));
    }

    public function test_duplicate_ios_start_cannot_overwrite_reserved_pending_slot(): void
    {
        $appState = str_repeat('x', 43);
        $appChallenge = $this->challengeForVerifier(str_repeat('y', 43));

        $this->startNativeOAuth('ios', $appState, '/app', $appChallenge);
        $reserved = Cache::get($this->pendingKey($appState));
        $this->assertSame('reserved', $reserved['status'] ?? null);
        $this->assertSame($appChallenge, $reserved['challenge'] ?? null);

        $response = $this->get(route('auth.google', [
            'app' => 'ios',
            'app_state' => $appState,
            'app_challenge' => $appChallenge,
            'next' => '/different',
        ]));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertSame($reserved, Cache::get($this->pendingKey($appState)));
    }

    public function test_ios_start_rejects_an_invalid_challenge_without_reserving_a_slot(): void
    {
        $appState = str_repeat('I', 43);

        $response = $this->get(route('auth.google', [
            'app' => 'ios',
            'app_state' => $appState,
            'app_challenge' => str_repeat('c', 42),
            'next' => '/app',
        ]));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertGuest();
        $this->assertNull(Cache::get($this->pendingKey($appState)));
        $this->assertFalse(session()->has('oauth_app_bridge'));
    }

    public function test_callback_cannot_overwrite_an_already_ready_pending_slot(): void
    {
        $appState = str_repeat('z', 43);
        $appVerifier = str_repeat('A', 43);
        $appChallenge = $this->challengeForVerifier($appVerifier);
        $oauthState = $this->startNativeOAuth('ios', $appState, '/app', $appChallenge);
        $user = User::factory()->create(['google_id' => 'ready-slot-google-id']);
        $existingToken = app(WebviewAuthController::class)->issueToken(
            (int) $user->id,
            $appState
        );
        $ready = [
            'status' => 'ready',
            'token' => $existingToken,
            'next' => '/existing',
            'challenge' => $appChallenge,
        ];
        Cache::put($this->pendingKey($appState), $ready, now()->addMinutes(2));
        $this->mockGoogleUser($user, 'ready-slot-google-id');

        $response = $this->get(route('auth.google.callback', [
            'code' => 'valid-code',
            'state' => $oauthState,
        ]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertSame($ready, Cache::get($this->pendingKey($appState)));
    }

    public function test_store_cannot_create_or_overwrite_a_non_reserved_slot(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('B', 43);
        $appChallenge = $this->challengeForVerifier(str_repeat('C', 43));
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id, $appState);
        $controller = app(WebviewAuthController::class);

        $this->assertFalse($controller->storePendingTransfer(
            $appState,
            $token,
            '/app',
            $appChallenge
        ));

        $unexpected = [
            'status' => 'unexpected',
            'challenge' => $appChallenge,
        ];
        Cache::put($this->pendingKey($appState), $unexpected, now()->addMinutes(2));
        $this->assertFalse($controller->storePendingTransfer(
            $appState,
            $token,
            '/app',
            $appChallenge
        ));
        $this->assertSame($unexpected, Cache::get($this->pendingKey($appState)));
    }

    public function test_ios_challenge_legacy_fallback_can_be_disabled_or_sunset(): void
    {
        config([
            'auth.native_oauth.allow_legacy_ios_without_challenge' => false,
        ]);

        $response = $this->get(route('auth.google', [
            'app' => 'ios',
            'app_state' => str_repeat('D', 43),
            'next' => '/app',
        ]));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_disabling_legacy_unbound_oauth_between_start_and_callback_fails_closed(): void
    {
        config([
            'auth.native_oauth.allow_legacy_unbound' => true,
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);

        $startResponse = $this->get(route('auth.google', [
            'app' => 'android',
            'next' => '/app?hml_source=android_app',
        ]));
        parse_str(
            (string) parse_url(
                (string) $startResponse->headers->get('Location'),
                PHP_URL_QUERY
            ),
            $query
        );
        $oauthState = (string) ($query['state'] ?? '');
        $this->assertNotSame('', $oauthState);
        $this->assertFalse(session()->has('oauth_app_state'));

        config(['auth.native_oauth.allow_legacy_unbound' => false]);
        $user = User::factory()->create(['google_id' => 'legacy-flag-flip-google-id']);
        $this->mockGoogleUser($user, 'legacy-flag-flip-google-id');

        $response = $this->get(route('auth.google.callback', [
            'code' => 'valid-code',
            'state' => $oauthState,
        ]));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_completion_returns_a_canonical_single_use_consume_url(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('c', 43);
        $appVerifier = str_repeat('n', 43);
        $appChallenge = $this->challengeForVerifier($appVerifier);
        $next = '/app?hml_source=ios_app';
        $controller = app(WebviewAuthController::class);
        $token = $controller->issueToken((int) $user->id, $appState);
        $this->assertTrue($controller->reservePendingTransfer($appState, $appChallenge));
        $this->assertTrue($controller->storePendingTransfer(
            $appState,
            $token,
            $next,
            $appChallenge
        ));

        $response = $this->postJson(route('auth.webview.complete'), [
            'app_state' => $appState,
            'app_verifier' => $appVerifier,
        ]);

        $this->assertGuest();
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/json');
        $this->assertStringContainsString(
            'no-store',
            (string) $response->headers->get('Cache-Control')
        );
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $response->assertExactJson([
            'consume_url' => 'https://holdmylemonade.com/auth/webview/consume'
                .'?token='.rawurlencode($token)
                .'&app_state='.$appState
                .'&next=%2Fapp%3Fhml_source%3Dios_app',
        ]);
        $this->assertNull(Cache::get($this->pendingKey($appState)));
    }

    public function test_completion_rejects_invalid_proof_inputs_without_authentication(): void
    {
        $validState = str_repeat('a', 43);
        $validVerifier = str_repeat('v', 43);
        $invalidPayloads = [
            [],
            ['app_state' => $validState],
            ['app_state' => 'short', 'app_verifier' => $validVerifier],
            ['app_state' => str_repeat('a', 129), 'app_verifier' => $validVerifier],
            ['app_state' => $validState, 'app_verifier' => 'short'],
            ['app_state' => $validState, 'app_verifier' => str_repeat('v', 129)],
            ['app_state' => $validState, 'app_verifier' => str_repeat('v', 42).'.'],
            ['app_state' => ['not-a-string'], 'app_verifier' => $validVerifier],
        ];

        foreach ($invalidPayloads as $payload) {
            $response = $this->postJson(route('auth.webview.complete'), $payload)
                ->assertStatus(422)
                ->assertExactJson(['message' => 'invalid_request'])
                ->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString(
                'no-store',
                (string) $response->headers->get('Cache-Control')
            );
            $this->assertGuest();
        }

        $this->post(route('auth.webview.complete'), [
            'app_state' => $validState,
            'app_verifier' => $validVerifier,
        ])->assertStatus(422);
        $this->assertGuest();
    }

    public function test_completion_is_one_time_and_replay_returns_neutral_not_found(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('d', 43);
        $appVerifier = str_repeat('o', 43);
        $appChallenge = $this->challengeForVerifier($appVerifier);
        $controller = app(WebviewAuthController::class);
        $token = $controller->issueToken((int) $user->id, $appState);
        $this->assertTrue($controller->reservePendingTransfer($appState, $appChallenge));
        $this->assertTrue($controller->storePendingTransfer(
            $appState,
            $token,
            '/app',
            $appChallenge
        ));

        $this->postJson(route('auth.webview.complete'), [
            'app_state' => $appState,
            'app_verifier' => $appVerifier,
        ])
            ->assertOk();
        $this->assertGuest();

        $this->postJson(route('auth.webview.complete'), [
            'app_state' => $appState,
            'app_verifier' => $appVerifier,
        ])
            ->assertStatus(404)
            ->assertExactJson(['message' => 'not_found']);
        $this->assertGuest();
    }

    public function test_wrong_verifier_does_not_consume_pending_transfer(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('p', 43);
        $appVerifier = str_repeat('q', 43);
        $appChallenge = $this->challengeForVerifier($appVerifier);
        $controller = app(WebviewAuthController::class);
        $token = $controller->issueToken((int) $user->id, $appState);
        $this->assertTrue($controller->reservePendingTransfer($appState, $appChallenge));
        $this->assertTrue($controller->storePendingTransfer(
            $appState,
            $token,
            '/app',
            $appChallenge
        ));

        $this->postJson(route('auth.webview.complete'), [
            'app_state' => $appState,
            'app_verifier' => str_repeat('r', 43),
        ])
            ->assertStatus(404)
            ->assertExactJson(['message' => 'not_found']);
        $this->assertNotNull(Cache::get($this->pendingKey($appState)));
        $this->assertGuest();

        $this->postJson(route('auth.webview.complete'), [
            'app_state' => $appState,
            'app_verifier' => $appVerifier,
        ])->assertOk();
        $this->assertNull(Cache::get($this->pendingKey($appState)));
        $this->assertGuest();
    }

    public function test_completion_rejects_mismatched_token_without_consuming_pending_transfer(): void
    {
        $user = User::factory()->create();
        $requestedState = str_repeat('e', 43);
        $otherState = str_repeat('f', 43);
        $appVerifier = str_repeat('s', 43);
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id, $otherState);
        Cache::put($this->pendingKey($requestedState), [
            'status' => 'ready',
            'token' => $token,
            'next' => '/app',
            'challenge' => $this->challengeForVerifier($appVerifier),
        ], now()->addMinutes(2));

        $this->postJson(route('auth.webview.complete'), [
            'app_state' => $requestedState,
            'app_verifier' => $appVerifier,
        ])
            ->assertStatus(404)
            ->assertExactJson(['message' => 'not_found']);

        $this->assertGuest();
        $this->assertNotNull(Cache::get($this->pendingKey($requestedState)));
    }

    public function test_completion_revalidates_token_expiry_after_taking_pending_transfer(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('g', 43);
        $appVerifier = str_repeat('t', 43);
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id, $appState);
        $this->travel(2)->minutes();
        $this->travel(1)->second();
        Cache::put($this->pendingKey($appState), [
            'status' => 'ready',
            'token' => $token,
            'next' => '/app',
            'challenge' => $this->challengeForVerifier($appVerifier),
        ], now()->addMinutes(2));

        $this->postJson(route('auth.webview.complete'), [
            'app_state' => $appState,
            'app_verifier' => $appVerifier,
        ])
            ->assertStatus(404)
            ->assertExactJson(['message' => 'not_found']);

        $this->assertGuest();
        $this->assertNotNull(Cache::get($this->pendingKey($appState)));
    }

    public function test_pending_transfer_expires_after_two_minutes(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('i', 43);
        $appVerifier = str_repeat('u', 43);
        $appChallenge = $this->challengeForVerifier($appVerifier);
        $controller = app(WebviewAuthController::class);
        $token = $controller->issueToken((int) $user->id, $appState);
        $this->assertTrue($controller->reservePendingTransfer($appState, $appChallenge));
        $this->assertTrue($controller->storePendingTransfer(
            $appState,
            $token,
            '/app',
            $appChallenge
        ));
        $this->assertNotNull(Cache::get($this->pendingKey($appState)));

        $this->travel(2)->minutes();
        $this->travel(1)->second();

        $this->assertNull(Cache::get($this->pendingKey($appState)));
        $this->postJson(route('auth.webview.complete'), [
            'app_state' => $appState,
            'app_verifier' => $appVerifier,
        ])
            ->assertStatus(404)
            ->assertExactJson(['message' => 'not_found']);
        $this->assertGuest();
    }

    public function test_pending_transfer_strips_an_unsafe_next_before_building_consume_url(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('h', 43);
        $appVerifier = str_repeat('w', 43);
        $appChallenge = $this->challengeForVerifier($appVerifier);
        $controller = app(WebviewAuthController::class);
        $token = $controller->issueToken((int) $user->id, $appState);
        $this->assertTrue($controller->reservePendingTransfer($appState, $appChallenge));
        $this->assertTrue($controller->storePendingTransfer(
            $appState,
            $token,
            '/\\evil.example',
            $appChallenge
        ));

        $response = $this->postJson(route('auth.webview.complete'), [
            'app_state' => $appState,
            'app_verifier' => $appVerifier,
        ]);

        $response->assertOk();
        $consumeUrl = (string) $response->json('consume_url');
        $this->assertSame('https', parse_url($consumeUrl, PHP_URL_SCHEME));
        $this->assertSame('holdmylemonade.com', parse_url($consumeUrl, PHP_URL_HOST));
        $this->assertNull(parse_url($consumeUrl, PHP_URL_PORT));
        $this->assertSame('/auth/webview/consume', parse_url($consumeUrl, PHP_URL_PATH));
        parse_str((string) parse_url($consumeUrl, PHP_URL_QUERY), $query);
        $this->assertSame($token, $query['token'] ?? null);
        $this->assertSame($appState, $query['app_state'] ?? null);
        $this->assertArrayNotHasKey('next', $query);
        $this->assertStringNotContainsString('evil.example', $consumeUrl);
        $this->assertGuest();
    }

    private function startNativeOAuth(
        string $platform,
        string $appState,
        string $next,
        string $appChallenge = ''
    ): string {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);

        $parameters = [
            'app' => $platform,
            'app_state' => $appState,
            'next' => $next,
        ];
        if ($appChallenge !== '') {
            $parameters['app_challenge'] = $appChallenge;
        }

        $response = $this->get(route('auth.google', $parameters));
        parse_str(
            (string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY),
            $query
        );

        $this->assertNotEmpty($query['state'] ?? null);

        return (string) $query['state'];
    }

    private function mockGoogleUser(User $user, string $googleId): void
    {
        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getId')->andReturn($googleId);
        $googleUser->shouldReceive('getEmail')->andReturn($user->email);
        $googleUser->shouldReceive('getName')->andReturn($user->name);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        $provider->shouldNotReceive('stateless');

        Socialite::shouldReceive('driver')
            ->once()
            ->with('google')
            ->andReturn($provider);
    }

    private function pendingKey(string $appState): string
    {
        return 'auth:webview:pending:'.hash('sha256', $appState);
    }

    private function challengeForVerifier(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        $padded = strtr($data, '-_', '+/');
        $padding = strlen($padded) % 4;
        if ($padding !== 0) {
            $padded .= str_repeat('=', 4 - $padding);
        }

        return (string) base64_decode($padded, true);
    }
}
