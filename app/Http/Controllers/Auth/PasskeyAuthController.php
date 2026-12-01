<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\PasskeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PasskeyAuthController extends Controller
{
    public function __construct(
        private readonly PasskeyService $passkeyService
    ) {}

    public function loginOptions(Request $request): JsonResponse
    {
        return response()->json(
            $this->passkeyService->buildLoginOptions($request)
        );
    }

    public function loginVerify(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'id' => ['nullable', 'string'],
            'rawId' => ['nullable', 'string'],
            'type' => ['required', 'string', 'in:public-key'],
            'response' => ['required', 'array'],
            'response.clientDataJSON' => ['required', 'string'],
            'response.authenticatorData' => ['required', 'string'],
            'response.signature' => ['required', 'string'],
            'response.userHandle' => ['nullable', 'string'],
        ]);

        $passkey = $this->passkeyService->verifyLogin($request, $payload);
        Auth::login($passkey->user, true);

        $request->session()->regenerate();
        $request->session()->forget(['demo_mode', 'original_parent_id']);
        $request->session()->put('just_logged_in', 'passkey');

        return response()->json([
            'redirect' => route('dashboard', absolute: false),
        ]);
    }
}
