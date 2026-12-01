<?php

namespace App\Services;

use App\Models\Passkey;
use App\Models\User;
use App\Support\WebAuthn\Base64Url;
use App\Support\WebAuthn\CborDecoder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PasskeyService
{
    private const LOGIN_CHALLENGE_SESSION_KEY = 'passkey.login_challenge';

    private const REGISTER_CHALLENGE_SESSION_KEY = 'passkey.register_challenge';

    /**
     * Native apps have no session: their login challenge waits in the cache
     * under an id the app sends back with the assertion.
     */
    private const API_LOGIN_CHALLENGE_CACHE_PREFIX = 'passkey:api-login:';

    /**
     * The native app adds a passkey over the token API, which has no
     * session either: its registration challenge waits in the cache too.
     */
    private const API_REGISTER_CHALLENGE_CACHE_PREFIX = 'passkey:api-register:';

    public function __construct(
        private readonly CborDecoder $cborDecoder
    ) {}

    public function buildLoginOptions(Request $request, ?string $challengeId = null): array
    {
        $challenge = $this->issueChallenge($request, $this->loginChallengeKey($challengeId), null);

        return [
            'publicKey' => [
                'challenge' => $challenge,
                'rpId' => $this->rpId(),
                'timeout' => $this->timeoutMs(),
                'userVerification' => 'preferred',
            ],
        ];
    }

    public function buildRegistrationOptions(Request $request, User $user, ?string $challengeId = null): array
    {
        $challenge = $this->issueChallenge($request, $this->registerChallengeKey($challengeId), (int) $user->id);

        $excludeCredentials = $user->passkeys()
            ->pluck('credential_id')
            ->map(fn (string $credentialId) => [
                'type' => 'public-key',
                'id' => $credentialId,
            ])
            ->values()
            ->all();

        $userName = $user->email ?: ($user->username ?: 'user-'.$user->id);
        $displayName = $user->name ?: 'User '.$user->id;

        return [
            'publicKey' => [
                'challenge' => $challenge,
                'rp' => [
                    'name' => (string) config('passkeys.rp_name'),
                    'id' => $this->rpId(),
                ],
                'user' => [
                    'id' => Base64Url::encode((string) $user->id),
                    'name' => $userName,
                    'displayName' => $displayName,
                ],
                'pubKeyCredParams' => [
                    ['type' => 'public-key', 'alg' => -7], // ES256
                ],
                'timeout' => $this->timeoutMs(),
                'attestation' => 'none',
                'authenticatorSelection' => [
                    'residentKey' => 'required',
                    'userVerification' => 'preferred',
                ],
                'excludeCredentials' => $excludeCredentials,
            ],
        ];
    }

    public function verifyRegistration(Request $request, User $user, array $payload, ?string $challengeId = null): array
    {
        $clientDataJson = Base64Url::decode(
            (string) Arr::get($payload, 'response.clientDataJSON', ''),
            'passkey',
            'Invalid passkey payload.'
        );
        $clientData = json_decode($clientDataJson, true);
        if (! is_array($clientData)) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $this->assertClientData(
            $request,
            $clientData,
            'webauthn.create',
            $this->registerChallengeKey($challengeId),
            (int) $user->id
        );

        $attestationObject = Base64Url::decode(
            (string) Arr::get($payload, 'response.attestationObject', ''),
            'passkey',
            'Invalid passkey payload.'
        );

        $attestation = $this->cborDecoder->decode($attestationObject);
        if (! is_array($attestation) || ! isset($attestation['authData']) || ! is_string($attestation['authData'])) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $authData = $this->parseAuthenticatorData($attestation['authData'], true);
        $this->assertRpIdHash($authData['rp_id_hash']);

        if (! $authData['user_present']) {
            $this->throwInvalid('Passkey verification failed.');
        }

        $requestCredentialId = $this->resolveCredentialId($payload, 'Passkey verification failed.');
        if ($requestCredentialId !== Base64Url::encode($authData['credential_id'])) {
            $this->throwInvalid('Passkey verification failed.');
        }

        $publicKeyPem = $this->convertCoseEc2ToPem($authData['credential_public_key']);

        return [
            'credential_id' => Base64Url::encode($authData['credential_id']),
            'public_key' => $publicKeyPem,
            'sign_count' => (int) $authData['sign_count'],
            'transports' => $this->sanitizeTransports(Arr::get($payload, 'transports', [])),
        ];
    }

    public function verifyLogin(Request $request, array $payload, ?string $challengeId = null): Passkey
    {
        $credentialId = $this->resolveCredentialId($payload, 'Passkey sign-in failed.');
        $passkey = Passkey::query()
            ->with('user')
            ->where('credential_id', $credentialId)
            ->first();

        if (! $passkey || ! $passkey->user || $passkey->user->role !== 'parent') {
            $this->throwInvalid('Passkey sign-in failed.');
        }

        $clientDataJson = Base64Url::decode(
            (string) Arr::get($payload, 'response.clientDataJSON', ''),
            'passkey',
            'Invalid passkey payload.'
        );
        $clientData = json_decode($clientDataJson, true);
        if (! is_array($clientData)) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $this->assertClientData(
            $request,
            $clientData,
            'webauthn.get',
            $this->loginChallengeKey($challengeId),
            null
        );

        $authenticatorData = Base64Url::decode(
            (string) Arr::get($payload, 'response.authenticatorData', ''),
            'passkey',
            'Invalid passkey payload.'
        );
        $signature = Base64Url::decode(
            (string) Arr::get($payload, 'response.signature', ''),
            'passkey',
            'Invalid passkey payload.'
        );

        $authData = $this->parseAuthenticatorData($authenticatorData, false);
        $this->assertRpIdHash($authData['rp_id_hash']);

        if (! $authData['user_present']) {
            $this->throwInvalid('Passkey sign-in failed.');
        }

        $signedData = $authenticatorData.hash('sha256', $clientDataJson, true);
        $verified = openssl_verify($signedData, $signature, $passkey->public_key, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            $this->throwInvalid('Passkey sign-in failed.');
        }

        $newSignCount = (int) $authData['sign_count'];
        $storedSignCount = (int) $passkey->sign_count;
        if ($newSignCount > 0 && $storedSignCount > 0 && $newSignCount <= $storedSignCount) {
            $this->throwInvalid('Passkey sign-in failed.');
        }

        if ($newSignCount > 0) {
            $passkey->sign_count = $newSignCount;
        }
        $passkey->last_used_at = now();
        $passkey->save();

        return $passkey;
    }

    private function loginChallengeKey(?string $challengeId): string
    {
        return $challengeId === null
            ? self::LOGIN_CHALLENGE_SESSION_KEY
            : self::API_LOGIN_CHALLENGE_CACHE_PREFIX.hash('sha256', $challengeId);
    }

    private function registerChallengeKey(?string $challengeId): string
    {
        return $challengeId === null
            ? self::REGISTER_CHALLENGE_SESSION_KEY
            : self::API_REGISTER_CHALLENGE_CACHE_PREFIX.hash('sha256', $challengeId);
    }

    private function isCacheKey(string $key): bool
    {
        return str_starts_with($key, self::API_LOGIN_CHALLENGE_CACHE_PREFIX)
            || str_starts_with($key, self::API_REGISTER_CHALLENGE_CACHE_PREFIX);
    }

    /**
     * Keeps a verified registration as the user's passkey. A credential
     * that already belongs to someone else is refused.
     *
     * @param  array{credential_id: string, public_key: string, sign_count: int, transports: array<int, string>}  $data
     */
    public function saveRegistration(User $user, array $data, string $label = ''): Passkey
    {
        $existing = Passkey::query()
            ->where('credential_id', $data['credential_id'])
            ->first();
        if ($existing && (int) $existing->user_id !== (int) $user->id) {
            throw ValidationException::withMessages([
                'passkey' => ['This passkey is already linked to another account.'],
            ]);
        }

        $name = trim($label);

        return $user->passkeys()->updateOrCreate(
            ['credential_id' => $data['credential_id']],
            [
                'name' => $name !== '' ? $name : 'Passkey',
                'public_key' => $data['public_key'],
                'sign_count' => $data['sign_count'],
                'transports' => $data['transports'],
                'last_used_at' => null,
            ]
        );
    }

    protected function issueChallenge(Request $request, string $sessionKey, ?int $userId): string
    {
        $challenge = Base64Url::encode(random_bytes(32));

        $state = [
            'challenge' => $challenge,
            'issued_at' => now()->timestamp,
            'user_id' => $userId,
        ];

        if ($this->isCacheKey($sessionKey)) {
            Cache::put($sessionKey, $state, now()->addSeconds(max(30, (int) config('passkeys.challenge_timeout_seconds', 300))));
        } else {
            $request->session()->put($sessionKey, $state);
        }

        return $challenge;
    }

    protected function consumeAndValidateChallenge(
        Request $request,
        string $sessionKey,
        ?string $clientChallenge,
        ?int $expectedUserId
    ): void {
        $state = $this->isCacheKey($sessionKey)
            ? Cache::pull($sessionKey)
            : $request->session()->pull($sessionKey);
        if (! is_array($state)) {
            $this->throwInvalid('Passkey challenge expired. Please try again.');
        }

        $issuedAt = (int) ($state['issued_at'] ?? 0);
        $timeoutSeconds = max(30, (int) config('passkeys.challenge_timeout_seconds', 300));
        if ($issuedAt <= 0 || now()->timestamp > ($issuedAt + $timeoutSeconds)) {
            $this->throwInvalid('Passkey challenge expired. Please try again.');
        }

        $serverChallenge = (string) ($state['challenge'] ?? '');
        if ($serverChallenge === '' || ! is_string($clientChallenge) || ! hash_equals($serverChallenge, $clientChallenge)) {
            $this->throwInvalid('Passkey challenge mismatch. Please try again.');
        }

        $challengeUserId = $state['user_id'] ?? null;
        if ($expectedUserId !== null && (int) $challengeUserId !== $expectedUserId) {
            $this->throwInvalid('Passkey challenge mismatch. Please try again.');
        }
    }

    protected function assertClientData(
        Request $request,
        array $clientData,
        string $expectedType,
        string $challengeSessionKey,
        ?int $expectedUserId
    ): void {
        $type = (string) ($clientData['type'] ?? '');
        if ($type !== $expectedType) {
            $this->throwInvalid('Passkey verification failed.');
        }

        $origin = $this->normalizeOrigin((string) ($clientData['origin'] ?? ''));
        if ($origin === '' || ! in_array($origin, $this->allowedOrigins(), true)) {
            Log::warning('passkey.invalid_origin', [
                'origin' => $origin,
                'allowed_origins' => $this->allowedOrigins(),
                'type' => (string) ($clientData['type'] ?? ''),
                'user_agent' => (string) $request->userAgent(),
            ]);
            $this->throwInvalid('Invalid passkey origin.');
        }

        $this->consumeAndValidateChallenge(
            $request,
            $challengeSessionKey,
            isset($clientData['challenge']) ? (string) $clientData['challenge'] : null,
            $expectedUserId
        );
    }

    protected function parseAuthenticatorData(string $authData, bool $requireAttestedCredentialData): array
    {
        if (strlen($authData) < 37) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $offset = 0;
        $rpIdHash = substr($authData, $offset, 32);
        $offset += 32;

        $flags = ord($authData[$offset]);
        $offset += 1;

        $signCount = unpack('N', substr($authData, $offset, 4))[1];
        $offset += 4;

        $hasAttestedCredentialData = (bool) ($flags & 0x40);

        $result = [
            'rp_id_hash' => $rpIdHash,
            'flags' => $flags,
            'sign_count' => (int) $signCount,
            'user_present' => (bool) ($flags & 0x01),
            'user_verified' => (bool) ($flags & 0x04),
            'has_attested_credential_data' => $hasAttestedCredentialData,
            'credential_id' => null,
            'credential_public_key' => null,
        ];

        if ($requireAttestedCredentialData && ! $hasAttestedCredentialData) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        if (! $hasAttestedCredentialData) {
            return $result;
        }

        if (strlen($authData) < $offset + 18) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $offset += 16; // AAGUID

        $credentialIdLength = unpack('n', substr($authData, $offset, 2))[1];
        $offset += 2;

        $credentialId = substr($authData, $offset, $credentialIdLength);
        if (strlen($credentialId) !== $credentialIdLength) {
            $this->throwInvalid('Invalid passkey payload.');
        }
        $offset += $credentialIdLength;

        $credentialPublicKey = $this->cborDecoder->decodeFromOffset($authData, $offset);
        if (! is_array($credentialPublicKey)) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $result['credential_id'] = $credentialId;
        $result['credential_public_key'] = $credentialPublicKey;

        return $result;
    }

    protected function assertRpIdHash(string $rpIdHash): void
    {
        $expected = hash('sha256', $this->rpId(), true);
        if (! hash_equals($expected, $rpIdHash)) {
            $this->throwInvalid('Passkey verification failed.');
        }
    }

    protected function convertCoseEc2ToPem(array $coseKey): string
    {
        $kty = $this->mapValue($coseKey, 1);
        $alg = $this->mapValue($coseKey, 3);
        $crv = $this->mapValue($coseKey, -1);
        $x = $this->mapValue($coseKey, -2);
        $y = $this->mapValue($coseKey, -3);

        if ((int) $kty !== 2 || (int) $alg !== -7 || (int) $crv !== 1) {
            $this->throwInvalid('Unsupported passkey type.');
        }
        if (! is_string($x) || ! is_string($y) || strlen($x) !== 32 || strlen($y) !== 32) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $derPrefix = hex2bin('3059301306072A8648CE3D020106082A8648CE3D030107034200');
        if ($derPrefix === false) {
            $this->throwInvalid('Passkey verification failed.');
        }

        $publicKeyDer = $derPrefix."\x04".$x.$y;

        return "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($publicKeyDer), 64, "\n")
            ."-----END PUBLIC KEY-----\n";
    }

    protected function mapValue(array $map, int $key)
    {
        if (array_key_exists($key, $map)) {
            return $map[$key];
        }

        $stringKey = (string) $key;
        if (array_key_exists($stringKey, $map)) {
            return $map[$stringKey];
        }

        return null;
    }

    protected function resolveCredentialId(array $payload, string $failureMessage): string
    {
        $rawId = (string) Arr::get($payload, 'rawId', '');
        $id = (string) Arr::get($payload, 'id', '');
        $credentialId = $rawId !== '' ? $rawId : $id;

        if ($credentialId === '') {
            $this->throwInvalid($failureMessage);
        }

        // Validate that the id is valid base64url.
        Base64Url::decode($credentialId, 'passkey', 'Invalid passkey payload.');

        return $credentialId;
    }

    protected function sanitizeTransports($transports): array
    {
        if (! is_array($transports)) {
            return [];
        }

        return collect($transports)
            ->filter(fn ($value) => is_string($value))
            ->map(fn (string $value) => trim(strtolower($value)))
            ->filter(fn (string $value) => $value !== '' && preg_match('/^[a-z0-9_-]+$/', $value))
            ->unique()
            ->values()
            ->all();
    }

    protected function rpId(): string
    {
        return (string) config('passkeys.rp_id');
    }

    protected function allowedOrigins(): array
    {
        return collect(config('passkeys.allowed_origins', []))
            ->map(fn ($origin) => $this->normalizeOrigin((string) $origin))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function normalizeOrigin(string $origin): string
    {
        $origin = trim($origin);
        if ($origin === '') {
            return '';
        }

        $parsed = parse_url($origin);
        if (! is_array($parsed)) {
            return strtolower(rtrim($origin, '/'));
        }

        $scheme = isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : '';
        $host = isset($parsed['host']) ? strtolower((string) $parsed['host']) : '';
        if ($scheme === '' || $host === '') {
            return strtolower(rtrim($origin, '/'));
        }

        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';

        return "{$scheme}://{$host}{$port}";
    }

    protected function timeoutMs(): int
    {
        return max(30, (int) config('passkeys.challenge_timeout_seconds', 300)) * 1000;
    }

    protected function throwInvalid(string $message)
    {
        throw ValidationException::withMessages([
            'passkey' => [$message],
        ]);
    }
}
