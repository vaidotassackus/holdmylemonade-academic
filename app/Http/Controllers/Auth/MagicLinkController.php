<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\MagicLoginLinkNotification;
use App\Notifications\NewFamilyRegistered;
use App\Services\FamilyCampaignAttributionRecorder;
use App\Services\ReferralRewardService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MagicLinkController extends Controller
{
    private const APP_STATE_SESSION_KEY = 'magic_link_app_state_hash';

    /** Where a browser sends the native app once it left a sign-in for it. Nothing secret. */
    private const NATIVE_COMPLETE_URL = 'holdmylemonade://magic-link/complete';

    public function __construct(
        private readonly ReferralRewardService $referrals,
        private readonly FamilyCampaignAttributionRecorder $campaignAttribution,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'referral_code' => ['nullable', 'string', 'max:24'],
            'app' => ['nullable', 'string', 'in:ios,android'],
            'next' => ['nullable', 'string', 'max:255'],
        ]);

        $email = strtolower($validated['email']);
        $referralCode = strtoupper(trim((string) ($validated['referral_code'] ?? '')));
        $appPlatform = (string) ($validated['app'] ?? '');
        $isAppRequest = in_array($appPlatform, ['ios', 'android'], true);

        if (! $isAppRequest) {
            $detectedPlatform = $this->detectAppPlatformFromUserAgent($request);
            if ($detectedPlatform !== null) {
                $appPlatform = $detectedPlatform;
                $isAppRequest = true;
            }
        }

        $appLinkParams = [];
        $appStateHash = '';
        if ($isAppRequest) {
            $appState = $this->generateAppState();
            $appStateHash = hash('sha256', $appState);
            $request->session()->put(self::APP_STATE_SESSION_KEY, $appStateHash);
            $appLinkParams = [
                'app' => $appPlatform,
                'app_state' => $appState,
                'next' => $this->sanitizeNextPath((string) ($validated['next'] ?? ''))
                    ?: "/app?hml_source={$appPlatform}_app",
            ];
        }

        try {
            $this->sendMagicLink($request, $email, $referralCode, $appLinkParams);
        } catch (ValidationException $e) {
            $storedAppStateHash = $request->session()->get(self::APP_STATE_SESSION_KEY);
            if (
                $appStateHash !== ''
                && is_string($storedAppStateHash)
                && hash_equals($storedAppStateHash, $appStateHash)
            ) {
                $request->session()->forget(self::APP_STATE_SESSION_KEY);
            }

            throw $e;
        }

        return back()->with('success', $this->translate('auth.magicLinkSent', 'Check your email. We\'ve sent a secure sign-in link.'));
    }

    /**
     * Finds or creates the parent for `$email` and emails a signed, single use
     * sign-in link. Shared by the web form and the native API, which sends no
     * app parameters: the link opens the app as a Universal Link, or the site.
     *
     * @param  array<string, string>  $extraParams
     *
     * @throws ValidationException when the account or the email fails
     */
    public function sendMagicLink(Request $request, string $email, string $referralCode = '', array $extraParams = []): User
    {
        $user = User::where('email', $email)->first();
        $isNewUser = ! $user;
        if (! $user) {
            try {
                $user = $this->createParentAccount($email, $referralCode, $request);
            } catch (QueryException $e) {
                if ($e->getCode() === '23000') {
                    $user = User::where('email', $email)->first();
                    $isNewUser = false;
                } else {
                    throw $e;
                }
            }
        }

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => [$this->translate('auth.magicLinkFailed', 'Unable to send magic link right now. Please try again.')],
            ]);
        }

        $token = Password::broker()->createToken($user);
        $expiresInMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60);
        $magicLinkParams = ['email' => $user->email, 'token' => $token];
        if ($isNewUser) {
            $magicLinkParams['new_user'] = '1';
        }

        $magicLink = URL::temporarySignedRoute(
            'magic-link.consume',
            now()->addMinutes($expiresInMinutes),
            array_merge($magicLinkParams, $extraParams)
        );

        try {
            $user->notify((new MagicLoginLinkNotification($magicLink))->locale(app()->getLocale()));
        } catch (\Throwable $e) {
            Log::warning('magic_link_send_failed', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'email' => [$this->translate('auth.magicLinkFailed', 'Unable to send magic link right now. Please try again.')],
            ]);
        }

        return $user;
    }

    /**
     * What every successful magic link sign-in does before the user is in:
     * the link stops working, the email counts as verified, referrals pay.
     */
    public function completeMagicLinkSignIn(User $user): void
    {
        Password::broker()->deleteToken($user);

        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
            event(new Verified($user));
        }

        $this->referrals->rewardForVerifiedUser($user->fresh());
    }

    public function consume(Request $request): RedirectResponse|Response
    {
        if (! $request->hasValidSignature()) {
            return redirect()->route('login')->with('error', $this->translate('auth.magicLinkInvalid', 'This sign-in link is invalid or expired. Request a new one.'));
        }

        $email = strtolower((string) $request->query('email', ''));
        $token = (string) $request->query('token', '');
        if ($email === '' || $token === '') {
            return redirect()->route('login')->with('error', $this->translate('auth.magicLinkInvalid', 'This sign-in link is invalid or expired. Request a new one.'));
        }

        $appPlatformInput = $request->query('app', '');
        $appStateInput = $request->query('app_state', '');
        if (! is_string($appPlatformInput) || ! is_string($appStateInput)) {
            return redirect()->route('login')->with('error', $this->translate('auth.magicLinkInvalid', 'This sign-in link is invalid or expired. Request a new one.'));
        }

        $appPlatform = $appPlatformInput;
        $appState = $appStateInput;
        $hasNativeParameters = $appPlatform !== '' || $appState !== '';
        if (
            $hasNativeParameters
            && (
                ! in_array($appPlatform, ['ios', 'android'], true)
                || ! $this->isValidAppState($appState)
            )
        ) {
            return redirect()->route('login')->with('error', $this->translate('auth.magicLinkInvalid', 'This sign-in link is invalid or expired. Request a new one.'));
        }

        $user = User::where('email', $email)->first();
        if (! $user || ! Password::broker()->tokenExists($user, $token)) {
            return redirect()->route('login')->with('error', $this->translate('auth.magicLinkInvalid', 'This sign-in link is invalid or expired. Request a new one.'));
        }

        // A link the native iOS app asked for normally opens the app
        // (Universal Link). Mail apps with their own browser and tracked
        // links land here instead: the sign-in is then handed to the app,
        // not finished in this browser.
        $handOff = $this->handOffToNativeApp($request, $user);
        if ($handOff) {
            return $handOff;
        }

        $isNativeAppLink = in_array($appPlatform, ['ios', 'android'], true);
        $isDirectNativeConsume = $isNativeAppLink
            && $this->detectAppPlatformFromUserAgent($request, allowLegacyWebView: true) === $appPlatform;
        if (
            $isNativeAppLink
            && ! $isDirectNativeConsume
            && ! config('auth.native_oauth.allow_legacy_unbound', true)
        ) {
            return redirect()->route('login')->with(
                'error',
                $this->translate('auth.magicLinkInvalid', 'This sign-in link is invalid or expired. Request a new one.')
            );
        }
        if (
            $isDirectNativeConsume
            && ! $this->hasMatchingAppState($request, $appState)
        ) {
            return redirect()->route('login')->with(
                'error',
                $this->translate('auth.magicLinkInvalid', 'This sign-in link is invalid or expired. Request a new one.')
            );
        }

        if ($isDirectNativeConsume) {
            $request->session()->forget(self::APP_STATE_SESSION_KEY);
        }

        $this->completeMagicLinkSignIn($user);

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->forget(['demo_mode', 'original_parent_id']);
        $request->session()->put('just_logged_in', 'magic_link');

        if ($isNativeAppLink) {
            $next = $this->sanitizeNextPath((string) $request->query('next', ''))
                ?: "/app?hml_source={$appPlatform}_app";

            // New builds receive the signed magic link as an exact Universal
            // Link / Android App Link and consume it directly in the WebView.
            if ($isDirectNativeConsume) {
                return redirect()->to($next);
            }

            // Temporary compatibility for Android/iOS builds released before
            // /magic-link/consume was registered as an App/Universal Link.
            // The fallback remains HTTPS-only and uses a signed, single-use,
            // two-minute token; it never exposes auth via a custom scheme.
            $bridgeToken = app(WebviewAuthController::class)->issueToken((int) $user->id);

            return redirect()->route('auth.webview.bridge', [
                'token' => $bridgeToken,
                'next' => $next,
            ]);
        }

        if ($request->boolean('new_user')) {
            return redirect()->route('onboarding')
                ->with('just_registered', 'magic_link');
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * The native app put a state and the hash of a secret it keeps into the
     * link it asked for. Opened in a browser on a phone, the link leaves
     * the finished sign-in waiting under that state (two minutes) and sends
     * the browser to the app with nothing secret in the address; only the
     * app holding the secret can claim it (POST /api/v1/auth/handoff), as
     * with Google. On any other device the link signs in on the web.
     */
    private function handOffToNativeApp(Request $request, User $user): ?Response
    {
        $state = $request->query('native_state', '');
        $challenge = $request->query('native_challenge', '');
        if (! is_string($state) || ! is_string($challenge) || $state === '' || $challenge === '') {
            return null;
        }

        // A phone: an iPhone, or an Android phone (whose browser may have
        // opened the link instead of the app).
        if (preg_match('/iPhone|iPod|Android/', (string) $request->userAgent()) !== 1) {
            return null;
        }

        $handoffs = app(WebviewAuthController::class);
        if (! $handoffs->reservePendingTransfer($state, $challenge)) {
            return null;
        }
        if (! $handoffs->storePendingTransfer($state, $handoffs->issueToken((int) $user->id, $state), '', $challenge)) {
            return null;
        }

        $this->completeMagicLinkSignIn($user);

        $nonce = Vite::cspNonce() ?? Str::random(40);

        return response()->view('auth.ios-oauth-complete', [
            'completionUrl' => self::NATIVE_COMPLETE_URL,
            'nonce' => $nonce,
        ])->withHeaders([
            'Cache-Control' => 'no-store, private, max-age=0',
            'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'",
        ]);
    }

    private function generateAppState(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function isValidAppState(string $state): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{43}\z/', $state) === 1;
    }

    private function hasMatchingAppState(Request $request, string $appState): bool
    {
        $storedHash = $request->session()->get(self::APP_STATE_SESSION_KEY);
        $expectedHash = is_string($storedHash)
            && preg_match('/\A[a-f0-9]{64}\z/', $storedHash) === 1
                ? $storedHash
                : str_repeat('0', 64);

        return hash_equals($expectedHash, hash('sha256', $appState));
    }

    /**
     * A new family for a parent who signs up without a form: by magic link,
     * or with Apple in the native app (which brings a name and its own id).
     *
     * @param  array<string, mixed>  $extra  more columns of the new user
     */
    public function createParentAccount(
        string $email,
        string $referralCodeInput,
        Request $request,
        ?string $name = null,
        string $method = 'magic_link',
        array $extra = [],
    ): User {
        $user = DB::transaction(function () use ($email, $referralCodeInput, $request, $name, $extra) {
            $newUser = User::create(array_merge([
                'name' => trim((string) $name) !== '' ? trim((string) $name) : $this->nameFromEmail($email),
                'email' => $email,
                'password' => Str::random(40),
                'role' => 'parent',
                'last_locale' => app()->getLocale(),
            ], $extra));

            $newFamilyReferralCode = $this->generateReferralCode();
            DB::table('families')->updateOrInsert(
                ['id' => $newUser->id],
                [
                    'name' => $newUser->name.' family',
                    'referral_code' => $newFamilyReferralCode,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            $newUser->family_id = $newUser->id;
            $newUser->save();

            $this->campaignAttribution->recordRegistration($newUser->family_id, $request);

            FamilyMember::updateOrCreate(
                ['family_id' => $newUser->family_id, 'user_id' => $newUser->id],
                [
                    'role_in_family' => 'other',
                    'is_primary' => true,
                ]
            );

            if ($referralCodeInput !== '') {
                $family = Family::find($newUser->family_id);
                if ($family) {
                    $this->referrals->recordPending($family, $referralCodeInput);
                }
            }

            return $newUser;
        });

        try {
            $adminEmail = config('services.admin_notifications.email');
            if ($adminEmail) {
                Notification::route('mail', $adminEmail)
                    ->notify(new NewFamilyRegistered($user, [
                        'role_in_family' => 'other',
                        'registration_method' => $method,
                        'ip' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]));
            }
        } catch (\Throwable $e) {
            Log::warning('new_family_notification_failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $user;
    }

    private function nameFromEmail(string $email): string
    {
        $localPart = Str::before($email, '@');
        $name = (string) Str::of($localPart)
            ->replace(['.', '_', '-'], ' ')
            ->squish()
            ->title();

        return $name !== '' ? $name : $this->translate('auth.defaultParentName', 'Parent');
    }

    private function detectAppPlatformFromUserAgent(Request $request, bool $allowLegacyWebView = false): ?string
    {
        // Facebook and Instagram use WebViews too. Only our app marker selects
        // the native bridge; the explicit app parameter still supports older apps.
        if (preg_match('/\bHoldMyLemonadeApp\/(ios|android)\b/i', (string) $request->userAgent(), $matches)) {
            return strtolower($matches[1]);
        }

        // Preserve old app links only after their signed app/state parameters
        // have been validated. A generic WebView must never start native login.
        if ($allowLegacyWebView) {
            $ua = strtolower((string) $request->userAgent());
            if (str_contains($ua, 'android') && str_contains($ua, 'wv')) {
                return 'android';
            }
            if (
                (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'ipod'))
                && ! str_contains($ua, 'safari/')
            ) {
                return 'ios';
            }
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

    private function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (Family::where('referral_code', $code)->exists());

        return $code;
    }

    private function translate(string $key, string $fallback, array $replace = []): string
    {
        $line = __($key, $replace);
        if ($line !== $key) {
            return $line;
        }

        foreach ($replace as $name => $value) {
            $fallback = str_replace(':'.$name, (string) $value, $fallback);
        }

        return $fallback;
    }
}
