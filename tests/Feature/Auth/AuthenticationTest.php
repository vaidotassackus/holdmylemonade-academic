<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\WebviewAuthController;
use App\Models\User;
use App\Notifications\MagicLoginLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_request_a_magic_link_from_login_screen(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $response = $this->post('/magic-link/request', [
            'email' => $user->email,
        ]);

        Notification::assertSentTo($user, MagicLoginLinkNotification::class);
        $response->assertSessionHasNoErrors();
    }

    public function test_users_can_authenticate_using_a_valid_magic_link(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/magic-link/request', [
            'email' => $user->email,
        ]);

        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });
        $this->assertStringNotContainsString('app=', $magicLink);
        $this->assertStringNotContainsString('app_state=', $magicLink);
        $this->assertFalse(session()->has('magic_link_app_state_hash'));

        $response = $this->get($magicLink);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_native_app_magic_link_is_consumed_directly_in_the_app_webview(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/magic-link/request', [
            'email' => $user->email,
            'app' => 'ios',
            'app_redirect' => 'https://evilholdmylemonade.com/capture',
            'next' => '/app?hml_source=ios_app',
        ]);

        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });

        $this->assertStringContainsString('app=ios', $magicLink);
        $this->assertStringNotContainsString('app_redirect=', $magicLink);
        $this->assertStringNotContainsString('evilholdmylemonade.com', $magicLink);
        $this->assertStringContainsString('next=%2Fapp%3Fhml_source%3Dios_app', $magicLink);
        parse_str((string) parse_url($magicLink, PHP_URL_QUERY), $magicLinkQuery);
        $appState = (string) ($magicLinkQuery['app_state'] ?? '');
        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $appState);
        $this->assertSame(
            hash('sha256', $appState),
            session('magic_link_app_state_hash')
        );
        $this->assertNotSame($appState, session('magic_link_app_state_hash'));

        $response = $this
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148')
            ->get($magicLink);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect('/app?hml_source=ios_app');
        $this->assertFalse(session()->has('magic_link_app_state_hash'));
    }

    public function test_legacy_native_magic_link_falls_back_to_https_only_bridge(): void
    {
        Notification::fake();
        config(['auth.native_oauth.allow_legacy_unbound' => true]);
        $user = User::factory()->create();

        $this->post('/magic-link/request', [
            'email' => $user->email,
            'app' => 'android',
            'next' => '/app?hml_source=android_app',
        ]);

        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });
        $this->assertStringContainsString('app_state=', $magicLink);

        $response = $this
            ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 Chrome/136.0 Mobile Safari/537.36')
            ->get($magicLink);

        $this->assertAuthenticatedAs($user);
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString(route('auth.webview.bridge', absolute: false), $location);
        $this->assertStringNotContainsString('app_state=', $location);
        $this->assertStringNotContainsString('holdmylemonade://', $location);
    }

    public function test_legacy_magic_bridge_can_be_disabled_while_direct_signed_consume_remains(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/magic-link/request', [
            'email' => $user->email,
            'app' => 'android',
            'next' => '/app?hml_source=android_app',
        ]);

        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });
        config(['auth.native_oauth.allow_legacy_unbound' => false]);

        $legacyResponse = $this->get($magicLink);
        $this->assertGuest();
        $legacyResponse->assertRedirect(route('login'));
        $legacyResponse->assertSessionHas('error');

        $directResponse = $this
            ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15; wv) AppleWebKit/537.36')
            ->get($magicLink);

        $this->assertAuthenticatedAs($user);
        $directResponse->assertRedirect('/app?hml_source=android_app');
    }

    public function test_native_magic_link_from_another_session_is_rejected_without_consuming_it(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/magic-link/request', [
            'email' => $user->email,
            'app' => 'android',
            'next' => '/app?hml_source=android_app',
        ]);

        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });
        parse_str((string) parse_url($magicLink, PHP_URL_QUERY), $query);
        $appState = (string) ($query['app_state'] ?? '');
        $token = (string) ($query['token'] ?? '');
        $legitimateStateHash = (string) session('magic_link_app_state_hash');
        $otherSessionHash = hash('sha256', str_repeat('x', 43));
        session()->put('magic_link_app_state_hash', $otherSessionHash);

        $attackerResponse = $this
            ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15; wv) AppleWebKit/537.36')
            ->get($magicLink);

        $this->assertGuest();
        $attackerResponse->assertRedirect(route('login'));
        $attackerResponse->assertSessionHas('error');
        $this->assertSame($otherSessionHash, session('magic_link_app_state_hash'));
        $this->assertTrue(Password::broker()->tokenExists($user, $token));

        session()->put('magic_link_app_state_hash', $legitimateStateHash);
        $legitimateResponse = $this
            ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15; wv) AppleWebKit/537.36')
            ->get($magicLink);

        $this->assertAuthenticatedAs($user);
        $legitimateResponse->assertRedirect('/app?hml_source=android_app');
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
        $this->assertFalse(session()->has('magic_link_app_state_hash'));
        $this->assertSame(hash('sha256', $appState), $legitimateStateHash);
    }

    public function test_native_magic_link_requires_a_valid_signed_app_state(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        $stateHash = hash('sha256', str_repeat('s', 43));
        session()->put('magic_link_app_state_hash', $stateHash);
        $linkWithoutState = URL::temporarySignedRoute(
            'magic-link.consume',
            now()->addMinutes(60),
            [
                'email' => $user->email,
                'token' => $token,
                'app' => 'ios',
                'next' => '/app?hml_source=ios_app',
            ]
        );

        $response = $this
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148')
            ->get($linkWithoutState);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
        $this->assertSame($stateHash, session('magic_link_app_state_hash'));
    }

    public function test_native_magic_link_rejects_a_backslash_next_path(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/magic-link/request', [
            'email' => $user->email,
            'app' => 'ios',
            'next' => '/\\evil.example',
        ]);

        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) {
            $this->assertStringNotContainsString('evil.example', $notification->magicLink);
            $this->assertStringContainsString(
                'next=%2Fapp%3Fhml_source%3Dios_app',
                $notification->magicLink
            );

            return true;
        });
    }

    public function test_webview_bridge_exposes_only_the_state_bound_https_app_link(): void
    {
        $appState = str_repeat('a', 43);
        $response = $this
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148')
            ->get(route('auth.webview.bridge', [
                'token' => 'payload.signature',
                'app_state' => $appState,
                'app_redirect' => 'https://evilholdmylemonade.com/capture',
                'next' => '/app?hml_source=ios_app',
            ]));

        $response->assertOk();
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $response->assertDontSee('evilholdmylemonade.com', false);
        $response->assertSee(
            'href="https://holdmylemonade.com/auth/webview/consume?token=payload.signature&amp;app_state='
                .$appState
                .'&amp;next=%2Fapp%3Fhml_source%3Dios_app"',
            false
        );
        $response->assertDontSee('holdmylemonade://', false);
        $response->assertDontSee('intent://', false);
        $response->assertDontSee('<script', false);
    }

    public function test_webview_bridge_ignores_client_supplied_redirect_urls(): void
    {
        $appState = str_repeat('a', 43);
        $redirects = [
            'https://evilholdmylemonade.com/capture',
            'https://holdmylemonade.com.evil.example/capture',
            'https://holdmylemonade.com@evil.example/capture',
            'https://holdmylemonade.com:8443/capture',
            'javascript://holdmylemonade.com/capture',
            'holdmylemonade://evil/capture',
        ];

        foreach ($redirects as $redirect) {
            $response = $this
                ->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 Chrome/136.0 Mobile Safari/537.36')
                ->get(route('auth.webview.bridge', [
                    'token' => 'payload.signature',
                    'app_state' => $appState,
                    'app_redirect' => $redirect,
                    'next' => '/app',
                ]));

            $response->assertOk();
            $response->assertDontSee($redirect, false);
            $response->assertSee(
                'https://holdmylemonade.com/auth/webview/consume?token=payload.signature',
                false
            );
            $response->assertDontSee('holdmylemonade://auth', false);
            $response->assertDontSee('intent://auth', false);
        }
    }

    public function test_legacy_webview_bridge_still_uses_only_the_exact_https_app_link(): void
    {
        $response = $this->get(route('auth.webview.bridge', [
            'token' => 'payload.signature',
            'next' => '/app?hml_source=android_app',
        ]));

        $response->assertOk();
        $response->assertSee(
            'href="https://holdmylemonade.com/auth/webview/consume?token=payload.signature&amp;next=%2Fapp%3Fhml_source%3Dandroid_app"',
            false
        );
        $response->assertDontSee('app_state=', false);
        $response->assertDontSee('holdmylemonade://', false);
        $response->assertDontSee('intent://', false);
    }

    public function test_native_google_oauth_uses_signed_device_bound_server_session_state(): void
    {
        $appState = str_repeat('a', 43);
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);

        $response = $this->get(route('auth.google', [
            'app' => 'ios',
            'app_state' => $appState,
            'app_redirect' => 'https://evilholdmylemonade.com/capture',
            'next' => '/app?hml_source=ios_app',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertNotEmpty($query['state'] ?? null);
        $this->assertSame(session('state'), $query['state']);
        $this->assertTrue(session('oauth_app_bridge'));
        $this->assertSame('ios', session('oauth_app_platform'));
        $this->assertSame('/app?hml_source=ios_app', session('oauth_app_next'));
        $this->assertSame($appState, session('oauth_app_state'));
        $this->assertNotSame($appState, $query['state']);
        $this->assertFalse(session()->has('oauth_app_redirect'));
        $this->assertStringNotContainsString('evilholdmylemonade.com', $location);
    }

    public function test_google_oauth_callback_rejects_mismatched_state(): void
    {
        $appState = str_repeat('a', 43);
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);

        $this->get(route('auth.google', [
            'app' => 'ios',
            'app_state' => $appState,
            'next' => '/app?hml_source=ios_app',
        ]));

        $response = $this->get(route('auth.google.callback', [
            'code' => 'attacker-code',
            'state' => 'attacker-state',
        ]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertFalse(session()->has('oauth_app_state'));
        $this->assertFalse(session()->has('state'));
    }

    public function test_legacy_native_google_oauth_uses_socialite_state_without_custom_scheme(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);

        $response = $this->get(route('auth.google', [
            'app' => 'android',
            'next' => '/app?hml_source=android_app',
            'app_redirect' => 'holdmylemonade://auth',
        ]));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertNotEmpty($query['state'] ?? null);
        $this->assertSame(session('state'), $query['state']);
        $this->assertTrue(session('oauth_app_bridge'));
        $this->assertFalse(session()->has('oauth_app_state'));
        $this->assertStringNotContainsString('holdmylemonade://', $location);
        $this->assertStringNotContainsString('app_redirect=', $location);
    }

    public function test_native_google_oauth_without_app_state_can_be_disabled(): void
    {
        config([
            'auth.native_oauth.allow_legacy_unbound' => false,
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);

        $response = $this->get(route('auth.google', [
            'app' => 'android',
            'next' => '/app?hml_source=android_app',
        ]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
    }

    public function test_native_google_oauth_rejects_a_backslash_next_path(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);

        $response = $this->get(route('auth.google', [
            'app' => 'ios',
            'app_state' => str_repeat('a', 43),
            'next' => '/\\evil.example',
        ]));

        $response->assertRedirect();
        $this->assertSame('', session('oauth_app_next'));
    }

    public function test_native_google_oauth_cancel_consumes_the_device_bound_state(): void
    {
        $appState = str_repeat('a', 43);
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);

        $startResponse = $this->get(route('auth.google', [
            'app' => 'ios',
            'app_state' => $appState,
            'next' => '/app?hml_source=ios_app',
        ]));
        parse_str(
            (string) parse_url((string) $startResponse->headers->get('Location'), PHP_URL_QUERY),
            $startQuery
        );

        $response = $this->get(route('auth.google.callback', [
            'error' => 'access_denied',
            'state' => (string) ($startQuery['state'] ?? ''),
        ]));

        $response->assertRedirect(route('login'));
        $this->assertFalse(session()->has('state'));
        $this->assertFalse(session()->has('oauth_app_state'));
        $this->assertFalse(session()->has('oauth_app_bridge'));
    }

    public function test_android_google_oauth_callback_ignores_legacy_client_redirect_session_data(): void
    {
        $appState = str_repeat('a', 43);
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
        ]);
        $startResponse = $this->get(route('auth.google', [
            'app' => 'android',
            'app_state' => $appState,
            'next' => '/app?hml_source=android_app',
        ]));
        parse_str(
            (string) parse_url((string) $startResponse->headers->get('Location'), PHP_URL_QUERY),
            $startQuery
        );
        $oauthState = (string) ($startQuery['state'] ?? '');
        session()->put('oauth_app_redirect', 'https://evilholdmylemonade.com/capture');

        $user = User::factory()->create([
            'google_id' => 'google-user-id',
        ]);

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->shouldReceive('getId')->andReturn('google-user-id');
        $googleUser->shouldReceive('getEmail')->andReturn($user->email);
        $googleUser->shouldReceive('getName')->andReturn($user->name);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        $provider->shouldNotReceive('stateless');

        Socialite::shouldReceive('driver')
            ->once()
            ->with('google')
            ->andReturn($provider);

        $response = $this->get(route('auth.google.callback', [
            'code' => 'valid-code',
            'state' => $oauthState,
        ]));

        $this->assertAuthenticatedAs($user);
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString(route('auth.webview.bridge', absolute: false), $location);
        $this->assertStringContainsString('app_state='.$appState, $location);
        $this->assertStringContainsString('next=%2Fapp%3Fhml_source%3Dandroid_app', $location);
        $this->assertStringNotContainsString('holdmylemonade://oauth-complete', $location);
        $this->assertStringNotContainsString('app_redirect=', $location);
        $this->assertStringNotContainsString('evilholdmylemonade.com', $location);
    }

    public function test_webview_login_token_can_only_be_consumed_once(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('a', 43);
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id, $appState);

        $firstResponse = $this->get(route('auth.webview.consume', [
            'token' => $token,
            'app_state' => $appState,
        ]));

        $firstResponse->assertRedirect();
        $this->assertAuthenticatedAs($user);

        Auth::logout();
        $this->assertGuest();

        $secondResponse = $this->get(route('auth.webview.consume', [
            'token' => $token,
            'app_state' => $appState,
        ]));

        $this->assertGuest();
        $secondResponse->assertRedirect(route('login'));
        $secondResponse->assertSessionHas('error');
    }

    public function test_legacy_webview_login_token_without_app_state_is_still_single_use(): void
    {
        $user = User::factory()->create();
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id);

        $firstResponse = $this->get(route('auth.webview.consume', ['token' => $token]));

        $firstResponse->assertRedirect();
        $this->assertAuthenticatedAs($user);

        Auth::logout();
        $secondResponse = $this->get(route('auth.webview.consume', ['token' => $token]));

        $this->assertGuest();
        $secondResponse->assertRedirect(route('login'));
        $secondResponse->assertSessionHas('error');
    }

    public function test_unbound_webview_token_consume_can_be_disabled(): void
    {
        $user = User::factory()->create();
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id);
        config(['auth.native_oauth.allow_legacy_unbound' => false]);

        $response = $this->get(route('auth.webview.consume', ['token' => $token]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
    }

    public function test_unbound_webview_token_issuance_can_be_disabled(): void
    {
        config(['auth.native_oauth.allow_legacy_unbound' => false]);

        $this->expectException(\InvalidArgumentException::class);

        app(WebviewAuthController::class)->issueToken(123);
    }

    public function test_state_bound_webview_token_rejects_a_different_device_state(): void
    {
        $user = User::factory()->create();
        $issuedState = str_repeat('a', 43);
        $otherState = str_repeat('b', 43);
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id, $issuedState);

        $response = $this->get(route('auth.webview.consume', [
            'token' => $token,
            'app_state' => $otherState,
        ]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
    }

    public function test_webview_login_rejects_a_backslash_next_redirect(): void
    {
        $user = User::factory()->create();
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id);

        $bridgeResponse = $this->get(route('auth.webview.bridge', [
            'token' => $token,
            'next' => '/\\evil.example',
        ]));

        $bridgeResponse->assertOk();
        $bridgeResponse->assertDontSee('evil.example', false);

        $consumeResponse = $this->get(route('auth.webview.consume', [
            'token' => $token,
            'next' => '/\\evil.example',
        ]));

        $this->assertAuthenticatedAs($user);
        $consumeResponse->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_webview_login_token_expires_after_two_minutes(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('a', 43);
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id, $appState);

        $this->travel(2)->minutes();
        $this->travel(1)->second();

        $response = $this->get(route('auth.webview.consume', [
            'token' => $token,
            'app_state' => $appState,
        ]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
    }

    public function test_webview_login_rejects_token_when_replay_cache_is_unavailable(): void
    {
        $user = User::factory()->create();
        $appState = str_repeat('a', 43);
        $token = app(WebviewAuthController::class)->issueToken((int) $user->id, $appState);

        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        Cache::shouldReceive('add')
            ->once()
            ->andThrow(new \RuntimeException('Cache unavailable'));

        $response = $this->get(route('auth.webview.consume', [
            'token' => $token,
            'app_state' => $appState,
        ]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
    }

    public function test_google_oauth_access_denied_is_treated_as_cancelled_sign_in(): void
    {
        Log::spy();

        $response = $this->get(route('auth.google.callback', [
            'error' => 'access_denied',
        ]));

        $response->assertRedirect(route('login'));
        $response->assertSessionMissing('error');

        Log::shouldHaveReceived('info')
            ->with('Google OAuth sign-in cancelled by user', Mockery::on(
                fn (array $context): bool => $context['error'] === 'access_denied'
            ))
            ->once();
        Log::shouldNotHaveReceived('error', ['Google OAuth returned error', Mockery::any()]);
    }

    public function test_google_oauth_non_cancel_errors_are_logged_as_errors(): void
    {
        Log::spy();

        $response = $this->get(route('auth.google.callback', [
            'error' => 'server_error',
        ]));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');

        Log::shouldHaveReceived('error')
            ->with('Google OAuth returned error', Mockery::on(
                fn (array $context): bool => $context['error'] === 'server_error'
            ))
            ->once();
    }

    public function test_users_can_not_authenticate_with_invalid_magic_link(): void
    {
        $user = User::factory()->create();

        $invalidMagicLink = URL::temporarySignedRoute(
            'magic-link.consume',
            now()->addMinutes(60),
            ['email' => $user->email, 'token' => 'invalid-token']
        );

        $response = $this->get($invalidMagicLink);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
    }

    public function test_kids_without_email_can_still_log_in_with_username_and_password(): void
    {
        $kid = User::factory()->create([
            'email' => null,
            'username' => 'kid-user',
            'role' => 'kid',
            'password' => 'password',
        ]);

        $response = $this->post('/login', [
            'login' => 'kid-user',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($kid);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
