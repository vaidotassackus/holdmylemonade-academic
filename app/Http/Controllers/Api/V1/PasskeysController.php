<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Passkey;
use App\Services\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * A parent's passkeys in the native app: the list, a new one and removing
 * one, as in web settings. The token API has no session, so the challenge
 * of a registration waits in the cache under an id the app sends back.
 */
class PasskeysController extends Controller
{
    public function __construct(
        private readonly PasskeyService $passkeys
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'passkeys' => $request->user()->passkeys()
                ->orderByDesc('id')
                ->get()
                ->map(fn (Passkey $passkey) => $this->present($passkey))
                ->values(),
        ]);
    }

    public function options(Request $request): JsonResponse
    {
        $challengeId = Str::random(48);

        return response()->json(array_merge(
            $this->passkeys->buildRegistrationOptions($request, $request->user(), $challengeId),
            ['challenge_id' => $challengeId],
        ));
    }

    /**
     * The registration in the API's snake_case, mapped to the WebAuthn
     * shape the web verifier reads.
     */
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'challenge_id' => ['required', 'string', 'size:48'],
            'credential_id' => ['required', 'string', 'max:1024'],
            'client_data_json' => ['required', 'string'],
            'attestation_object' => ['required', 'string'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);

        $user = $request->user();
        $data = $this->passkeys->verifyRegistration($request, $user, [
            'id' => $input['credential_id'],
            'rawId' => $input['credential_id'],
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => $input['client_data_json'],
                'attestationObject' => $input['attestation_object'],
            ],
            // A passkey made on the phone lives in the phone.
            'transports' => ['internal'],
        ], $input['challenge_id']);

        $passkey = $this->passkeys->saveRegistration($user, $data, (string) ($input['label'] ?? ''));

        return response()->json(['passkey' => $this->present($passkey)], 201);
    }

    public function destroy(Request $request, Passkey $passkey): JsonResponse
    {
        abort_unless((int) $passkey->user_id === (int) $request->user()->id, 403);

        $passkey->delete();

        return response()->json(['removed' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Passkey $passkey): array
    {
        return [
            'id' => $passkey->id,
            'name' => $passkey->name ?: 'Passkey',
            'last_used_at' => $passkey->last_used_at?->toIso8601String(),
            'created_at' => $passkey->created_at?->toIso8601String(),
        ];
    }
}
