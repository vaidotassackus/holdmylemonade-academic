<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Auth\MagicLinkController;
use App\Http\Controllers\Auth\WebviewAuthController;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ApiLocale;
use App\Models\User;
use App\Services\AppleIdentityVerifier;
use App\Services\NativeTokenIssuer;
use App\Services\PasskeyService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * The web's other sign-in methods for the native app, each ending in a
 * Sanctum token instead of a web session. They reuse the web code paths:
 *
 * - Magic link: the same email and signed link. On a phone with the app the
 *   link opens the app (Universal Link), which posts its query string here.
 * - Passkey: the same verification; the challenge waits in the cache.
 * - Google: the same Socialite flow in ASWebAuthenticationSession; the app
 *   claims the finished sign-in with its PKCE style verifier.
 * - Apple: only the app has it. The system sheet gives the app an identity
 *   token, which is verified here against Apple's keys.
 */
class NativeAuthController extends Controller
{
    /** The name AppTokenController gives the old app's token. */
    private const LEGACY_TOKEN_NAME = 'app-shortcuts';

    public function __construct(private readonly NativeTokenIssuer $issuer) {}

    public function requestMagicLink(Request $request, MagicLinkController $magicLinks): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'referral_code' => ['nullable', 'string', 'max:24'],
            // For a link that ends up in a browser instead of the app: a
            // state and the SHA-256 (base64url) of a secret the app keeps.
            'native_state' => ['nullable', 'string', 'regex:/\\A[A-Za-z0-9_-]{32,128}\\z/'],
            'native_challenge' => ['nullable', 'string', 'regex:/\\A[A-Za-z0-9_-]{43}\\z/'],
        ]);

        $handOff = [];
        if (! empty($validated['native_state']) && ! empty($validated['native_challenge'])) {
            $handOff = [
                'native_state' => $validated['native_state'],
                'native_challenge' => $validated['native_challenge'],
            ];
        }

        $magicLinks->sendMagicLink(
            $request,
            strtolower($validated['email']),
            strtoupper(trim((string) ($validated['referral_code'] ?? ''))),
            $handOff,
        );

        return response()->json([
            'message' => __('auth.magicLinkSent'),
        ], 202);
    }

    public function consumeMagicLink(Request $request, MagicLinkController $magicLinks): JsonResponse
    {
        $validated = $request->validate([
            // Everything after "?" in the link from the email.
            'query' => ['required', 'string', 'max:4096'],
        ]);

        // Rebuild the link on this server's own URL, so the signature is
        // checked exactly as the web checks it.
        $link = Request::create(route('magic-link.consume').'?'.ltrim($validated['query'], '?'));
        if (! URL::hasValidSignature($link)) {
            return $this->invalidMagicLink();
        }

        $email = strtolower((string) $link->query('email', ''));
        $token = (string) $link->query('token', '');
        $user = $email !== '' ? User::where('email', $email)->first() : null;
        if (! $user || $token === '' || ! Password::broker()->tokenExists($user, $token)) {
            return $this->invalidMagicLink();
        }

        $magicLinks->completeMagicLinkSignIn($user);

        return $this->signedIn($user->fresh(), $request, $link->boolean('new_user'));
    }

    public function passkeyOptions(Request $request, PasskeyService $passkeys): JsonResponse
    {
        $challengeId = Str::random(48);

        return response()->json(array_merge(
            $passkeys->buildLoginOptions($request, $challengeId),
            ['challenge_id' => $challengeId],
        ));
    }

    /**
     * The assertion in the API's snake_case (the app's encoder writes keys
     * that way); it is mapped to the WebAuthn shape the web verifier reads.
     */
    public function verifyPasskey(Request $request, PasskeyService $passkeys): JsonResponse
    {
        $input = $request->validate([
            'challenge_id' => ['required', 'string', 'size:48'],
            'credential_id' => ['required', 'string', 'max:1024'],
            'client_data_json' => ['required', 'string'],
            'authenticator_data' => ['required', 'string'],
            'signature' => ['required', 'string'],
            'user_handle' => ['nullable', 'string'],
        ]);

        $passkey = $passkeys->verifyLogin($request, [
            'id' => $input['credential_id'],
            'rawId' => $input['credential_id'],
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $input['client_data_json'],
                'authenticatorData' => $input['authenticator_data'],
                'signature' => $input['signature'],
                'userHandle' => $input['user_handle'] ?? null,
            ],
        ], $input['challenge_id']);

        return $this->signedIn($passkey->user, $request);
    }

    /**
     * Google on iOS: the browser part ends at holdmylemonade://oauth-complete
     * with nothing secret in it; the app proves it started the flow.
     */
    public function claimHandoff(Request $request, WebviewAuthController $handoffs): JsonResponse
    {
        $validated = $request->validate([
            'app_state' => ['required', 'string', 'max:128'],
            'app_verifier' => ['required', 'string', 'max:128'],
        ]);

        $pending = $handoffs->takePendingTransfer($validated['app_state'], $validated['app_verifier']);
        $user = $pending ? User::find($pending['user_id']) : null;
        if (! $user) {
            return response()->json(['message' => __('auth.google.error')], 404);
        }

        return $this->signedIn($user, $request);
    }

    /**
     * Sign in with Apple. The person is found by Apple's id, then by the
     * email Apple vouches for; a new email starts a new family, as a magic
     * link does. The name comes only with the first authorization, so the
     * app sends it along.
     */
    public function apple(Request $request, AppleIdentityVerifier $apple, MagicLinkController $magicLinks): JsonResponse
    {
        $input = $request->validate([
            'identity_token' => ['required', 'string', 'max:8192'],
            'nonce' => ['required', 'string', 'min:16', 'max:128'],
            'name' => ['nullable', 'string', 'max:255'],
            'referral_code' => ['nullable', 'string', 'max:24'],
        ]);

        $identity = $apple->verify($input['identity_token'], $input['nonce']);
        if (! $identity) {
            return response()->json(['message' => __('auth.apple.error')], 422);
        }

        $user = User::where('apple_id', $identity['sub'])->first();
        $isNewUser = false;

        if (! $user) {
            $email = $identity['email'];
            if (! $email || ! $identity['email_verified']) {
                return response()->json(['message' => __('auth.apple.noEmail')], 422);
            }

            $user = User::where('email', $email)->first();
            if ($user) {
                $user->forceFill(['apple_id' => $identity['sub']])->save();
            } else {
                $name = trim((string) ($input['name'] ?? ''));
                // "Hide My Email" gives an address nobody would want as a name.
                if ($name === '' && str_ends_with($email, '@privaterelay.appleid.com')) {
                    $name = __('auth.defaultParentName');
                }

                try {
                    $user = $magicLinks->createParentAccount(
                        $email,
                        strtoupper(trim((string) ($input['referral_code'] ?? ''))),
                        $request,
                        $name,
                        'apple',
                        ['apple_id' => $identity['sub']],
                    );
                    $isNewUser = true;
                } catch (QueryException $e) {
                    // Two taps at once: the other request made the account.
                    $user = User::where('apple_id', $identity['sub'])->orWhere('email', $email)->first();
                    if (! $user) {
                        throw $e;
                    }
                }
            }
        }

        $magicLinks->completeMagicLinkSignIn($user);

        return $this->signedIn($user->fresh(), $request, $isNewUser);
    }

    /**
     * The old (WebView) app kept one API token, named "app-shortcuts", for
     * its Siri shortcuts. The native app that replaces it as an update
     * finds that token in the Keychain and trades it here for a token of
     * its own, so nobody is signed out by the update. Only that token can
     * be traded: any other one is already a native token.
     */
    public function exchangeLegacyToken(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->currentAccessToken()?->name === self::LEGACY_TOKEN_NAME, 403);

        return $this->signedIn($user, $request);
    }

    /**
     * The old Android app was a WebView and kept its sign-in in cookies.
     * The native app that replaces it (same package, so the cookies are
     * still on the phone) sends them here once and gets a token back, so
     * nobody meets a sign-in screen after the update. The web session is
     * closed: it has been traded.
     */
    public function exchangeWebSession(Request $request): JsonResponse
    {
        // Only the native Android app sends this header. A web page cannot
        // add it to a cross-site request without a preflight, and the
        // session cookie is SameSite=Lax anyway.
        abort_unless(
            str_starts_with((string) $request->header(ApiLocale::CLIENT_HEADER), ApiLocale::NATIVE_CLIENT_PREFIX.'android'),
            403
        );

        $guard = Auth::guard('web');
        $user = $guard->user();
        if (! $user instanceof User) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // The phone was handed to a kid on the web ("switch to kid"): it
        // is the parent's phone, and the app has its own guarded kid mode.
        $parent = User::find($request->session()->get('original_parent_id'));
        if ($parent && $parent->role === 'parent' && $parent->family_id === $user->family_id) {
            $user = $parent;
        }

        abort_if($request->session()->get('demo_mode', false) || $user->isDemo(), 403);
        abort_unless(in_array($user->role, ['parent', 'kid'], true) && $user->family_id, 403);

        $response = $this->signedIn($user, $request);

        // This session only. The "remember me" cookie is left valid, or the
        // person's other browsers would be signed out with it; the app
        // deletes its own copy of the cookies after the trade.
        $guard->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $response;
    }

    private function signedIn(User $user, Request $request, bool $isNewUser = false): JsonResponse
    {
        return response()->json([
            'token' => $this->issuer->issue($user, $request),
            'user' => MeController::profile($user),
            'is_new_user' => $isNewUser,
        ]);
    }

    private function invalidMagicLink(): JsonResponse
    {
        return response()->json(['message' => __('auth.magicLinkInvalid')], 422);
    }
}
