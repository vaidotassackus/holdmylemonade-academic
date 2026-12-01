<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WebviewAuthController extends Controller
{
    private const CONSUME_URL = 'https://holdmylemonade.com/auth/webview/consume';

    private const PENDING_PREFIX = 'auth:webview:pending:';

    public function bridge(Request $request)
    {
        $token = (string) $request->query('token', '');
        $next = $this->sanitizeNextPath((string) $request->query('next', ''));
        $appState = (string) $request->query('app_state', '');

        if ($token === '' || ($appState !== '' && ! $this->isValidAppState($appState))) {
            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        // Authentication material is handed back only through the verified
        // HTTPS Universal Link / Android App Link. A custom URL scheme can be
        // claimed by another installed app and must never carry this token.
        $consumeUrl = $this->buildConsumeUrl($token, $appState, $next);

        $this->debugLog('Webview auth bridge target', [
            'has_next' => $next !== '',
        ]);

        $html = <<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Continue in app</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; margin: 0; padding: 24px; color: #111; background: linear-gradient(135deg, #fef3c7 0%, #fdfdfb 100%); min-height: 100vh; }
        .card { max-width: 380px; margin: 8vh auto 0; border-radius: 20px; padding: 32px 24px; background: #fff; text-align: center; box-shadow: 0 4px 24px rgba(0,0,0,0.08); }
        .logo { margin-bottom: 16px; line-height: 0; }
        h1 { font-size: 22px; margin: 0 0 8px; color: #111; font-weight: 700; }
        .subtitle { margin: 0 0 24px; color: #6b7280; font-size: 15px; line-height: 1.5; }
        .btn { display: block; width: 100%; padding: 16px 24px; border-radius: 14px; background: #4f46e5; color: #fff; text-decoration: none; font-weight: 600; font-size: 17px; border: none; cursor: pointer; transition: transform 0.1s, background 0.2s; margin-bottom: 12px; }
        .btn:hover { background: #4338ca; }
        .btn:active { transform: scale(0.98); background: #3730a3; }
        .hint { color: #9ca3af; font-size: 12px; margin-top: 8px; line-height: 1.4; }
        .check { color: #10b981; margin-right: 4px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="logo"><svg viewBox="0 0 12 12" width="48" height="48" shape-rendering="crispEdges" aria-hidden="true"><path fill="#FFD94D" d="M4 4h4v1h-4zM3 5h1v1h-1zM6 5h3v1h-3zM2 6h1v1h-1zM4 6h6v1h-6zM1 7h10v1h-10zM2 8h7v1h-7zM3 9h4v1h-4z"/><path fill="#F2B528" d="M9 8h1v1h-1zM7 9h2v1h-2zM4 10h4v1h-4z"/><path fill="#FFFFFF" d="M4 5h2v1h-2zM3 6h1v1h-1z"/><path fill="#6FE3A6" d="M8 2h2v1h-2zM7 3h2v1h-2z"/><path fill="#151515" d="M8 1h2v1h-2zM7 2h1v1h-1zM10 2h1v1h-1zM4 3h3v1h-3zM9 3h1v1h-1zM3 4h1v1h-1zM8 4h1v1h-1zM2 5h1v1h-1zM9 5h1v1h-1zM1 6h1v1h-1zM10 6h1v1h-1zM0 7h1v1h-1zM11 7h1v1h-1zM1 8h1v1h-1zM10 8h1v1h-1zM2 9h1v1h-1zM9 9h1v1h-1zM3 10h1v1h-1zM8 10h1v1h-1zM4 11h4v1h-4z"/></svg></div>
        <a class="btn" href="__CONSUME_URL__" rel="noreferrer">Open Hold My Lemonade</a>
        <p class="hint"><span class="check">✓</span>You're signed in securely</p>
    </div>
</body>
</html>
HTML;

        $html = str_replace('__CONSUME_URL__', $this->escapeHtml($consumeUrl), $html);

        return response($html)
            ->header('Content-Security-Policy', $this->bridgeContentSecurityPolicy())
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function complete(Request $request): JsonResponse
    {
        $appState = $request->input('app_state');
        $appVerifier = $request->input('app_verifier');
        if (
            ! $request->isJson()
            || ! is_string($appState)
            || ! $this->isValidAppState($appState)
            || ! is_string($appVerifier)
            || ! $this->isValidAppVerifier($appVerifier)
        ) {
            return $this->completionResponse(['message' => 'invalid_request'], 422);
        }

        $pending = $this->takePendingTransfer($appState, $appVerifier);

        if (! is_array($pending)) {
            return $this->completionResponse(['message' => 'not_found'], 404);
        }

        $token = $pending['token'] ?? null;
        $next = $pending['next'] ?? '';
        if (! is_string($token) || ! is_string($next)) {
            return $this->completionResponse(['message' => 'not_found'], 404);
        }

        return $this->completionResponse([
            'consume_url' => $this->buildConsumeUrl(
                $token,
                $appState,
                $this->sanitizeNextPath($next)
            ),
        ]);
    }

    /**
     * Claims a finished native sign-in (Google on iOS): checks the PKCE style
     * verifier against the stored challenge and removes the pending entry, so
     * it works once. Returns the handoff token, the next path and the user id.
     * The v1 app turns it into a web session (complete, consume); the native
     * v2 app turns it into an API token (Api\V1\NativeAuthController).
     *
     * @return array{token: string, next: string, user_id: int}|null
     */
    public function takePendingTransfer(string $appState, string $appVerifier): ?array
    {
        if (! $this->isValidAppState($appState) || ! $this->isValidAppVerifier($appVerifier)) {
            return null;
        }

        try {
            return Cache::lock($this->pendingLockKey($appState), 5)
                ->block(2, function () use ($appState, $appVerifier) {
                    $pending = Cache::get($this->pendingKey($appState));
                    if (
                        ! is_array($pending)
                        || ($pending['status'] ?? null) !== 'ready'
                    ) {
                        return null;
                    }

                    $token = $pending['token'] ?? null;
                    $next = $pending['next'] ?? '';
                    $challenge = $pending['challenge'] ?? null;
                    if (
                        ! is_string($token)
                        || ! is_string($next)
                        || ! is_string($challenge)
                        || ! $this->isValidAppChallenge($challenge)
                        || ! hash_equals($challenge, $this->challengeForVerifier($appVerifier))
                    ) {
                        return null;
                    }

                    $payload = $this->verifyToken($token);
                    if (! $this->isTokenBoundToAppState($payload, $appState)) {
                        return null;
                    }

                    if (! Cache::forget($this->pendingKey($appState))) {
                        return null;
                    }

                    return [
                        'token' => $token,
                        'next' => $next,
                        'user_id' => (int) ($payload['uid'] ?? 0),
                    ];
                });
        } catch (\Throwable $e) {
            Log::warning('webview_pending_transfer_read_failed', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    public function consume(Request $request): RedirectResponse
    {
        $token = (string) $request->input('token', '');
        $next = $this->sanitizeNextPath((string) $request->input('next', ''));
        $appState = (string) $request->input('app_state', '');

        if ($token === '' || ($appState !== '' && ! $this->isValidAppState($appState))) {
            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        $payload = $this->verifyToken($token);
        $signedAppState = (string) ($payload['app_state'] ?? '');
        $hasBoundState = $signedAppState !== '';
        if (! $payload || empty($payload['uid'])) {
            return redirect()->route('login')->with('error', __('auth.google.error'));
        }
        if (
            ($hasBoundState && (
                ! $this->isValidAppState($signedAppState)
                || ! $this->isValidAppState($appState)
                || ! hash_equals($signedAppState, $appState)
            ))
            || (! $hasBoundState && $appState !== '')
            || (! $hasBoundState && ! $this->allowsLegacyUnbound())
        ) {
            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        $expiresAt = (int) ($payload['exp'] ?? 0);
        $ttl = max(1, $expiresAt - now()->timestamp);
        $replayKey = 'auth:webview:consumed:'.hash('sha256', $token);
        try {
            $isFirstUse = Cache::add($replayKey, true, now()->addSeconds($ttl));
        } catch (\Throwable $e) {
            Log::warning('webview_token_replay_cache_failed', [
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        if (! $isFirstUse) {
            return redirect()->route('login')->with('error', __('auth.google.error'));
        }

        Auth::loginUsingId((int) $payload['uid'], true);
        $request->session()->regenerate();

        if ($next !== '' && str_starts_with($next, '/')) {
            return redirect()->to($next);
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function issueToken(int $userId, ?string $appState = null): string
    {
        $appState = (string) $appState;
        if ($appState !== '' && ! $this->isValidAppState($appState)) {
            throw new \InvalidArgumentException('Invalid native application state.');
        }
        if ($appState === '' && ! $this->allowsLegacyUnbound()) {
            throw new \InvalidArgumentException('Unbound native authentication is disabled.');
        }

        $payload = [
            'uid' => $userId,
            'exp' => now()->addMinutes(2)->timestamp,
            'nonce' => Str::random(12),
        ];
        if ($appState !== '') {
            $payload['app_state'] = $appState;
        }

        $encoded = $this->base64UrlEncode(json_encode($payload));
        $sig = $this->base64UrlEncode(hash_hmac('sha256', $encoded, $this->signingKey(), true));

        return $encoded.'.'.$sig;
    }

    public function reservePendingTransfer(string $appState, string $appChallenge): bool
    {
        if (
            ! $this->isValidAppState($appState)
            || ! $this->isValidAppChallenge($appChallenge)
        ) {
            return false;
        }

        try {
            return Cache::add(
                $this->pendingKey($appState),
                [
                    'status' => 'reserved',
                    'challenge' => $appChallenge,
                ],
                now()->addMinutes(15)
            );
        } catch (\Throwable $e) {
            Log::warning('webview_pending_transfer_reservation_failed', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function storePendingTransfer(
        string $appState,
        string $token,
        string $next,
        string $appChallenge
    ): bool {
        if (
            ! $this->isValidAppState($appState)
            || ! $this->isValidAppChallenge($appChallenge)
        ) {
            return false;
        }

        try {
            return (bool) Cache::lock($this->pendingLockKey($appState), 5)
                ->block(2, function () use ($appState, $token, $next, $appChallenge) {
                    $pending = Cache::get($this->pendingKey($appState));
                    if (
                        ! is_array($pending)
                        || ($pending['status'] ?? null) !== 'reserved'
                        || ! is_string($pending['challenge'] ?? null)
                        || ! hash_equals($appChallenge, $pending['challenge'])
                    ) {
                        return false;
                    }

                    $payload = $this->verifyToken($token);
                    if (! $this->isTokenBoundToAppState($payload, $appState)) {
                        return false;
                    }

                    return Cache::put(
                        $this->pendingKey($appState),
                        [
                            'status' => 'ready',
                            'token' => $token,
                            'next' => $this->sanitizeNextPath($next),
                            'challenge' => $appChallenge,
                        ],
                        now()->addMinutes(2)
                    );
                });
        } catch (\Throwable $e) {
            Log::warning('webview_pending_transfer_write_failed', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadB64, $sigB64] = $parts;
        $expected = $this->base64UrlEncode(hash_hmac('sha256', $payloadB64, $this->signingKey(), true));
        if (! hash_equals($expected, $sigB64)) {
            return null;
        }

        $decoded = $this->base64UrlDecode($payloadB64);
        if (! $decoded) {
            return null;
        }

        $payload = json_decode($decoded, true);
        if (! is_array($payload)) {
            return null;
        }

        $exp = (int) ($payload['exp'] ?? 0);
        if ($exp <= 0 || now()->timestamp > $exp) {
            return null;
        }

        return $payload;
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
        $padLen = strlen($padded) % 4;
        if ($padLen) {
            $padded .= str_repeat('=', 4 - $padLen);
        }
        $decoded = base64_decode($padded, true);

        return $decoded === false ? null : $decoded;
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

    private function isValidAppState(string $state): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{32,128}\z/', $state) === 1;
    }

    private function isValidAppChallenge(string $challenge): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{43}\z/', $challenge) === 1;
    }

    private function isValidAppVerifier(string $verifier): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{43,128}\z/', $verifier) === 1;
    }

    private function challengeForVerifier(string $verifier): string
    {
        return $this->base64UrlEncode(hash('sha256', $verifier, true));
    }

    private function allowsLegacyUnbound(): bool
    {
        return (bool) config('auth.native_oauth.allow_legacy_unbound', true);
    }

    private function isTokenBoundToAppState(?array $payload, string $appState): bool
    {
        $userId = is_array($payload) ? ($payload['uid'] ?? null) : null;
        $signedAppState = is_array($payload) ? ($payload['app_state'] ?? null) : null;

        return is_int($userId)
            && $userId > 0
            && is_string($signedAppState)
            && $this->isValidAppState($signedAppState)
            && hash_equals($appState, $signedAppState);
    }

    private function pendingKey(string $appState): string
    {
        return self::PENDING_PREFIX.hash('sha256', $appState);
    }

    private function pendingLockKey(string $appState): string
    {
        return $this->pendingKey($appState).':lock';
    }

    private function buildConsumeUrl(string $token, string $appState = '', string $next = ''): string
    {
        $query = ['token' => $token];
        if ($appState !== '') {
            $query['app_state'] = $appState;
        }
        if ($next !== '') {
            $query['next'] = $next;
        }

        return self::CONSUME_URL.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function completionResponse(array $data, int $status = 200): JsonResponse
    {
        return response()
            ->json($data, $status)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function bridgeContentSecurityPolicy(): string
    {
        return "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; connect-src 'none'; font-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'";
    }

    private function debugLog(string $message, array $context = []): void
    {
        if (app()->environment(['local', 'testing'])) {
            Log::info($message, $context);
        }
    }
}
