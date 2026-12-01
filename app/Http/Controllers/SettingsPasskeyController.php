<?php

namespace App\Http\Controllers;

use App\Models\Passkey;
use App\Services\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsPasskeyController extends Controller
{
    public function __construct(
        private readonly PasskeyService $passkeyService
    ) {}

    public function registerOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->role !== 'parent') {
            abort(403);
        }

        return response()->json(
            $this->passkeyService->buildRegistrationOptions($request, $user)
        );
    }

    public function registerVerify(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->role !== 'parent') {
            abort(403);
        }

        $payload = $request->validate([
            'id' => ['nullable', 'string'],
            'rawId' => ['nullable', 'string'],
            'type' => ['required', 'string', 'in:public-key'],
            'response' => ['required', 'array'],
            'response.clientDataJSON' => ['required', 'string'],
            'response.attestationObject' => ['required', 'string'],
            'label' => ['nullable', 'string', 'max:120'],
            'transports' => ['nullable', 'array'],
            'transports.*' => ['string', 'max:30'],
        ]);

        $data = $this->passkeyService->verifyRegistration($request, $user, $payload);
        $passkey = $this->passkeyService->saveRegistration($user, $data, (string) ($payload['label'] ?? ''));

        return response()->json([
            'message' => 'Passkey added.',
            'passkey' => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'last_used_at' => optional($passkey->last_used_at)?->toDateTimeString(),
                'created_at' => optional($passkey->created_at)?->toDateTimeString(),
            ],
        ]);
    }

    public function destroy(Request $request, Passkey $passkey): JsonResponse
    {
        $user = $request->user();
        if (! $user || (int) $passkey->user_id !== (int) $user->id) {
            abort(403);
        }

        $passkey->delete();

        return response()->json([
            'message' => 'Passkey removed.',
        ]);
    }
}
