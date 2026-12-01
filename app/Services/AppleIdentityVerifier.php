<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Checks the identity token of Sign in with Apple from the native app: a
 * JWT Apple signs with one of its published keys, issued for this app, and
 * carrying the hash of the nonce the app made for this one sign-in.
 */
class AppleIdentityVerifier
{
    private const ISSUER = 'https://appleid.apple.com';

    private const KEYS_URL = 'https://appleid.apple.com/auth/keys';

    private const KEYS_CACHE_KEY = 'apple:identity-keys';

    private const REFRESH_LOCK_KEY = 'apple:identity-keys-refreshed';

    /**
     * @return array{sub: string, email: ?string, email_verified: bool}|null null when the token is not Apple's, not for this app, expired, or not for this nonce
     */
    public function verify(string $identityToken, string $rawNonce): ?array
    {
        $keys = $this->keys();
        // Apple rotates its keys: a key id we have not seen is worth one
        // fresh look, at most once a minute.
        if (! $this->hasKey($keys, $this->keyId($identityToken)) && Cache::add(self::REFRESH_LOCK_KEY, 1, 60)) {
            $keys = $this->keys(fresh: true);
        }

        $claims = $this->decode($identityToken, $keys);
        if (! $claims) {
            return null;
        }

        if (($claims['iss'] ?? null) !== self::ISSUER) {
            return null;
        }

        $audiences = array_values(array_filter((array) config('services.apple.client_ids', [])));
        if (! in_array((string) ($claims['aud'] ?? ''), $audiences, true)) {
            return null;
        }

        $nonce = (string) ($claims['nonce'] ?? '');
        if ($nonce === '' || ! hash_equals($nonce, hash('sha256', $rawNonce))) {
            return null;
        }

        $subject = (string) ($claims['sub'] ?? '');
        if ($subject === '') {
            return null;
        }

        $email = strtolower(trim((string) ($claims['email'] ?? '')));

        return [
            'sub' => $subject,
            'email' => $email !== '' ? $email : null,
            // Apple sends true or the string "true".
            'email_verified' => filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * @param  array<string, mixed>  $keys
     * @return array<string, mixed>|null
     */
    private function decode(string $token, array $keys): ?array
    {
        if (empty($keys['keys'])) {
            return null;
        }

        $leeway = JWT::$leeway;
        JWT::$leeway = 30;
        try {
            return (array) JWT::decode($token, JWK::parseKeySet($keys, 'RS256'));
        } catch (\Throwable) {
            return null;
        } finally {
            JWT::$leeway = $leeway;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function keys(bool $fresh = false): array
    {
        if (! $fresh) {
            $cached = Cache::get(self::KEYS_CACHE_KEY);
            if (is_array($cached) && ! empty($cached['keys'])) {
                return $cached;
            }
        }

        try {
            $keys = Http::timeout(5)->acceptJson()->get(self::KEYS_URL)->json();
        } catch (\Throwable $e) {
            Log::warning('apple_identity_keys_unavailable', ['error' => $e->getMessage()]);
            $keys = null;
        }

        if (! is_array($keys) || empty($keys['keys'])) {
            // Better the keys we had than none.
            $cached = Cache::get(self::KEYS_CACHE_KEY);

            return is_array($cached) ? $cached : [];
        }

        Cache::put(self::KEYS_CACHE_KEY, $keys, now()->addHours(12));

        return $keys;
    }

    private function keyId(string $token): ?string
    {
        $header = json_decode((string) base64_decode(strtr(explode('.', $token)[0] ?? '', '-_', '+/'), true), true);

        return is_array($header) && is_string($header['kid'] ?? null) ? $header['kid'] : null;
    }

    /**
     * @param  array<string, mixed>  $keys
     */
    private function hasKey(array $keys, ?string $keyId): bool
    {
        if ($keyId === null) {
            return true;
        }

        return collect($keys['keys'] ?? [])->contains(fn ($key) => ($key['kid'] ?? null) === $keyId);
    }
}
