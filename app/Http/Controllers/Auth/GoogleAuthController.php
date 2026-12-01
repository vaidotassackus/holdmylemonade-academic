<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\NewFamilyRegistered;
use App\Services\FamilyCampaignAttributionRecorder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;

class GoogleAuthController extends Controller
{
    private const IOS_OAUTH_COMPLETE_URL = 'holdmylemonade://oauth-complete';

    public function __construct(
        private readonly FamilyCampaignAttributionRecorder $campaignAttribution,
    ) {}

    public function redirect(Request $request): RedirectResponse
    {
        $this->debugLog('Google OAuth redirect initiated', [
            'has_app' => $request->has('app'),
            'app_value' => $request->input('app'),
        ]);

        $appNext = '';
        $appPlatform = '';
        $appState = '';
        $appChallenge = '';

        // Store app bridge params for native apps (iOS / Android WebView)
        if ($request->has('app') && in_array($request->input('app'), ['ios', 'android'], true)) {
            $appPlatform = (string) $request->input('app');
        } else {
            // Fallback: detect app WebView by user agent (in case app params are missing)
            $appPlatform = $this->detectAppPlatformFromUserAgent($request) ?? '';
        }

        $isAppRequest = $appPlatform !== '';
        if ($isAppRequest) {
            $appNext = $this->sanitizeNextPath((string) $request->input('next', ''));
            $appStateInput = $request->input('app_state', '');
            $appChallengeInput = $request->input('app_challenge', '');
            if (! is_string($appStateInput) || ! is_string($appChallengeInput)) {
                return redirect()->route('login')->with('error', __('auth.google.error'));
            }

            $appState = $appStateInput;
            if ($appState !== '' && ! $this->isValidAppState($appState)) {
                return redirect()->route('login')->with('error', __('auth.google.error'));
            }
            if ($appState === '' && ! $this->allowsLegacyUnbound()) {
                return redirect()->route('login')->with('error', __('auth.google.error'));
            }

            // iOS always proves itself with a challenge. The native Android
            // app (v2) does too; the old Android WebView app sends none and
            // keeps its HTTPS bridge.
            if ($appPlatform === 'ios' || $appChallengeInput !== '') {
                $appChallenge = $appChallengeInput;
                if (
                    ($appChallenge !== '' && (
                        $appState === ''
                        || ! $this->isValidAppChallenge($appChallenge)
                    ))
                    || (
                        $appPlatform === 'ios'
                        && $appState !== ''
                        && $appChallenge === ''
                        && ! $this->allowsLegacyIosWithoutChallenge()
                    )
                ) {
                    return redirect()->route('login')->with('error', __('auth.google.error'));
                }
            }

            $request->session()->put('oauth_app_bridge', true);
            $request->session()->put('oauth_app_platform', $appPlatform);
            $request->session()->put('oauth_app_next', $appNext);
            if ($appState !== '') {
                $request->session()->put('oauth_app_state', $appState);
            } else {
                $request->session()->forget('oauth_app_state');
            }
            if ($appChallenge !== '') {
                $request->session()->put('oauth_app_challenge', $appChallenge);
            } else {
                $request->session()->forget('oauth_app_challenge');
            }
        }

        if (Auth::check() && ! $isAppRequest) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        if (
            $appState !== ''
            && $appChallenge !== ''
            && ! app(WebviewAuthController::class)->reservePendingTransfer(
                $appState,
                $appChallenge
            )
        ) {
            $this->clearNativeOAuthSession($request);

            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        $parameters = [
            'prompt' => 'select_account',
        ];
        $nativeOAuthState = '';
        if ($isAppRequest && $appState !== '') {
            $nativeOAuthState = $this->issueNativeOAuthState($appState, $appChallenge);
            $parameters['state'] = $nativeOAuthState;
        }

        $driver = Socialite::driver('google')->scopes(['openid', 'profile', 'email']);
        $driver = $driver->with($parameters);
        $response = $driver->redirect();

        if ($isAppRequest && $nativeOAuthState !== '') {
            // Socialite creates its own session state during redirect(). The
            // provider URL above intentionally carries our signed,
            // device-bound state, so keep the same value in the session for
            // Socialite's one-time callback comparison.
            $request->session()->put('state', $nativeOAuthState);
        }

        return $response;
    }

    public function callback(Request $request): Response
    {
        $this->debugLog('Google OAuth callback started', [
            'has_code' => $request->has('code'),
            'has_error' => $request->has('error'),
            'error' => $request->input('error'),
        ]);

        // No code and no error = duplicate/stale callback (common on Android)
        if (! $request->has('code') && ! $request->has('error')) {
            if (Auth::check()) {
                return redirect()->intended(route('dashboard', absolute: false));
            }

            return redirect()->route('login');
        }

        $isNativeCallback = (bool) $request->session()->get('oauth_app_bridge', false);
        $hasDeviceBoundState = (string) $request->session()->get('oauth_app_state', '') !== '';
        if (
            $isNativeCallback
            && $hasDeviceBoundState
            && ! $this->hasValidNativeOAuthCallbackState($request)
        ) {
            $this->clearNativeOAuthSession($request);

            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        // Check if Google returned an error
        if ($request->has('error')) {
            if ($isNativeCallback) {
                // Socialite does not run for provider errors, so explicitly
                // consume the otherwise one-time state here.
                $request->session()->pull('state');
                $this->clearNativeOAuthSession($request);
            }

            $error = (string) $request->input('error');
            $context = [
                'error' => $error,
                'error_description' => $request->input('error_description'),
            ];

            if ($error === 'access_denied') {
                Log::info('Google OAuth sign-in cancelled by user', $context);

                return redirect()->route('login');
            }

            Log::error('Google OAuth returned error', $context);

            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Exception $e) {
            if ($isNativeCallback) {
                $this->clearNativeOAuthSession($request);
            }
            Log::error('Google OAuth callback error', [
                'error' => $e->getMessage(),
                'exception_class' => get_class($e),
                'code' => $request->input('code') ? 'present' : 'missing',
            ]);

            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        $googleId = $googleUser->getId();
        $email = $googleUser->getEmail() ? strtolower($googleUser->getEmail()) : null;
        $name = $googleUser->getName();

        $this->debugLog('Google OAuth user data', [
            'google_id_prefix' => is_string($googleId) ? substr($googleId, 0, 8) : null,
            'has_email' => ! empty($email),
        ]);

        if (! $email) {
            Log::error('Google OAuth: no email returned');

            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        // 1. Check if user exists by google_id
        $user = User::where('google_id', $googleId)->first();

        if ($user) {
            Auth::login($user, true);

            return $this->redirectAfterLogin($request, $user->id, null, 'google');
        }

        // 2. Check if user exists by email (link accounts)
        $user = User::where('email', $email)->first();

        if ($user) {
            // Link Google account to existing user
            $user->update(['google_id' => $googleId]);
            Auth::login($user, true);

            return $this->redirectAfterLogin($request, $user->id, null, 'google');
        }

        // 3. Create new user (parent by default)
        try {
            $user = DB::transaction(function () use ($googleId, $email, $name, $request) {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'google_id' => $googleId,
                    'password' => bcrypt(Str::random(32)),
                    'role' => 'parent',
                    'email_verified_at' => now(), // Google email is verified
                ]);

                // Create family
                $referralCode = $this->generateReferralCode();
                DB::table('families')->updateOrInsert(
                    ['id' => $user->id],
                    [
                        'name' => $user->name.' family',
                        'referral_code' => $referralCode,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );

                // Link user to family
                $user->family_id = $user->id;
                $user->save();

                $this->campaignAttribution->recordRegistration($user->family_id, $request);

                // Create FamilyMember record
                FamilyMember::updateOrCreate(
                    ['family_id' => $user->family_id, 'user_id' => $user->id],
                    [
                        'role_in_family' => 'mother', // Default role
                        'is_primary' => true,
                    ]
                );

                return $user;
            });

            // Send admin notification
            try {
                $adminEmail = config('services.admin_notifications.email');
                if ($adminEmail) {
                    Notification::route('mail', $adminEmail)
                        ->notify(new NewFamilyRegistered($user, [
                            'role_in_family' => 'mother',
                            'registration_method' => 'google',
                        ]));
                }
            } catch (\Throwable $e) {
                Log::warning('new_family_notification_failed', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            event(new Registered($user));
            Auth::login($user, true);

            return $this->redirectAfterLogin($request, $user->id, route('onboarding'), 'google', true);
        } catch (\Exception $e) {
            Log::error('Google OAuth registration error', [
                'error' => $e->getMessage(),
                'exception_class' => get_class($e),
            ]);

            return redirect()->route('login')->with('error', __('auth.google.error'));
        }
    }

    private function redirectAfterLogin(Request $request, int $userId, ?string $fallback = null, ?string $method = null, bool $isNewUser = false): Response
    {
        $fallback = $fallback ?? route('dashboard', absolute: false);
        $useBridge = (bool) $request->session()->pull('oauth_app_bridge', false);
        $appPlatform = (string) $request->session()->pull('oauth_app_platform', '');
        $appState = (string) $request->session()->pull('oauth_app_state', '');
        $appChallenge = (string) $request->session()->pull('oauth_app_challenge', '');
        $request->session()->forget('oauth_app_redirect');
        $next = $this->sanitizeNextPath((string) $request->session()->pull('oauth_app_next', ''));

        $this->debugLog('Google OAuth redirectAfterLogin debug', [
            'user_id' => $userId,
            'session_useBridge' => $useBridge,
        ]);

        if ($useBridge) {
            if ($appState === '' && ! $this->allowsLegacyUnbound()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('error', __('auth.google.error'));
            }
            if ($appState !== '' && ! $this->isValidAppState($appState)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('error', __('auth.google.error'));
            }
            if (
                ($appChallenge !== '' && (
                    ! in_array($appPlatform, ['ios', 'android'], true)
                    || ! $this->isValidAppChallenge($appChallenge)
                ))
                || (
                    $appPlatform === 'ios'
                    && $appState !== ''
                    && $appChallenge === ''
                    && ! $this->allowsLegacyIosWithoutChallenge()
                )
            ) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('error', __('auth.google.error'));
            }

            // Temporary compatibility for already-released app builds:
            // missing app_state falls back to Socialite's one-time session
            // state plus the signed, single-use two-minute HTTPS token.
            $webviewAuth = app(WebviewAuthController::class);
            $token = $webviewAuth->issueToken(
                $userId,
                $appState !== '' ? $appState : null
            );
            $this->debugLog('Google OAuth app bridge redirect', [
                'user_id' => $userId,
                'app_platform' => $appPlatform,
                'has_token' => $token !== '',
            ]);

            // A challenge means a native app that claims the sign-in itself
            // (iOS, and the native Android app).
            if ($appState !== '' && $appChallenge !== '') {
                if (! $webviewAuth->storePendingTransfer(
                    $appState,
                    $token,
                    $next,
                    $appChallenge
                )) {
                    Log::warning('native_oauth_pending_transfer_failed', ['platform' => $appPlatform]);
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return redirect()->route('login')->with('error', __('auth.google.error'));
                }

                $this->debugLog('Google OAuth rendering native completion signal', ['platform' => $appPlatform]);

                // An HTTP redirect inherits the incoming URL fragment, even
                // an empty '#'. Released iOS clients reject such callbacks.
                // A document navigation emits the exact, credential-free URL
                // without weakening the native callback or verifier checks.
                $nonce = Vite::cspNonce() ?? Str::random(40);

                return response()->view('auth.ios-oauth-complete', [
                    'completionUrl' => self::IOS_OAUTH_COMPLETE_URL,
                    'nonce' => $nonce,
                ])->withHeaders([
                    'Cache-Control' => 'no-store, private, max-age=0',
                    'Referrer-Policy' => 'no-referrer',
                    'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
                ]);
            }

            // Use bridge page for all app platforms (iOS and Android).
            // This avoids unreliable direct custom-scheme redirects from in-app browsers.
            $this->debugLog('Google OAuth redirecting to bridge URL', [
                'platform' => $appPlatform,
            ]);

            $bridgeParams = [
                'token' => $token,
                'next' => $next,
            ];
            if ($appState !== '') {
                $bridgeParams['app_state'] = $appState;
            }

            return redirect()->route('auth.webview.bridge', $bridgeParams);
        }

        $redirect = redirect()->intended($fallback);
        $this->debugLog('Google OAuth redirecting to fallback');

        // Add GA tracking flash data after redirect is prepared
        if ($method) {
            if ($isNewUser) {
                $redirect->with('just_registered', $method);
            } else {
                $redirect->with('just_logged_in', $method);
            }
        }

        return $redirect;
    }

    private function hasValidNativeOAuthCallbackState(Request $request): bool
    {
        $callbackState = (string) $request->input('state', '');
        $sessionState = (string) $request->session()->get('state', '');
        $appState = (string) $request->session()->get('oauth_app_state', '');
        $appChallenge = (string) $request->session()->get('oauth_app_challenge', '');

        if (
            $callbackState === ''
            || $sessionState === ''
            || ! hash_equals($sessionState, $callbackState)
            || ! $this->isValidAppState($appState)
        ) {
            return false;
        }

        return $this->verifyNativeOAuthState($callbackState, $appState, $appChallenge);
    }

    private function clearNativeOAuthSession(Request $request): void
    {
        $request->session()->forget([
            'state',
            'oauth_app_bridge',
            'oauth_app_platform',
            'oauth_app_next',
            'oauth_app_state',
            'oauth_app_challenge',
            'oauth_app_redirect',
        ]);
    }

    private function issueNativeOAuthState(string $appState, string $appChallenge = ''): string
    {
        $payload = [
            'app_state' => $appState,
            'exp' => now()->addMinutes(10)->timestamp,
            'nonce' => Str::random(16),
        ];
        if ($appChallenge !== '') {
            $payload['app_challenge'] = $appChallenge;
        }
        $encoded = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = $this->base64UrlEncode(
            hash_hmac('sha256', $encoded, $this->signingKey(), true)
        );

        return $encoded.'.'.$signature;
    }

    private function verifyNativeOAuthState(
        string $state,
        string $appState,
        string $appChallenge = ''
    ): bool {
        $parts = explode('.', $state, 2);
        if (count($parts) !== 2) {
            return false;
        }

        [$payloadB64, $signature] = $parts;
        $expected = $this->base64UrlEncode(
            hash_hmac('sha256', $payloadB64, $this->signingKey(), true)
        );
        if (! hash_equals($expected, $signature)) {
            return false;
        }

        $decoded = $this->base64UrlDecode($payloadB64);
        if ($decoded === null) {
            return false;
        }

        $payload = json_decode($decoded, true);
        if (! is_array($payload)) {
            return false;
        }

        $signedAppState = (string) ($payload['app_state'] ?? '');
        $signedAppChallenge = (string) ($payload['app_challenge'] ?? '');
        $expiresAt = (int) ($payload['exp'] ?? 0);

        return $this->isValidAppState($signedAppState)
            && hash_equals($appState, $signedAppState)
            && (
                ($appChallenge === '' && $signedAppChallenge === '')
                || (
                    $this->isValidAppChallenge($appChallenge)
                    && $this->isValidAppChallenge($signedAppChallenge)
                    && hash_equals($appChallenge, $signedAppChallenge)
                )
            )
            && $expiresAt >= now()->timestamp;
    }

    private function isValidAppState(string $state): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{32,128}\z/', $state) === 1;
    }

    private function isValidAppChallenge(string $challenge): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{43}\z/', $challenge) === 1;
    }

    private function allowsLegacyIosWithoutChallenge(): bool
    {
        if (! config('auth.native_oauth.allow_legacy_ios_without_challenge', true)) {
            return false;
        }

        $sunset = config('auth.native_oauth.legacy_ios_without_challenge_until');
        if (! is_string($sunset) || trim($sunset) === '') {
            return true;
        }

        try {
            return now()->lessThan(\Illuminate\Support\Carbon::parse($sunset));
        } catch (\Throwable) {
            return false;
        }
    }

    private function allowsLegacyUnbound(): bool
    {
        return (bool) config('auth.native_oauth.allow_legacy_unbound', true);
    }

    private function signingKey(): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        return $key;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        $padded = strtr($data, '-_', '+/');
        $padding = strlen($padded) % 4;
        if ($padding !== 0) {
            $padded .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($padded, true);

        return $decoded === false ? null : $decoded;
    }

    private function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (Family::where('referral_code', $code)->exists());

        return $code;
    }

    private function detectAppPlatformFromUserAgent(Request $request): ?string
    {
        // Facebook and Instagram use WebViews too. Only our app marker selects
        // the native bridge; the explicit app parameter still supports older apps.
        if (preg_match('/\bHoldMyLemonadeApp\/(ios|android)\b/i', (string) $request->userAgent(), $matches)) {
            return strtolower($matches[1]);
        }

        return null;
    }

    private function sanitizeNextPath(string $next): string
    {
        if (
            $next === ''
            || ! str_starts_with($next, '/')
            || str_starts_with($next, '//')
            || str_contains($next, '\\')
        ) {
            return '';
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $next)) {
            return '';
        }

        return $next;
    }

    private function debugLog(string $message, array $context = []): void
    {
        if (app()->environment(['local', 'testing'])) {
            Log::info($message, $context);
        }
    }
}
