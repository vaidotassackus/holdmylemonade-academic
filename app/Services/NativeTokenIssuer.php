<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Issues the Sanctum token a native app signs in with, whatever the method
 * (password, magic link, passkey or Google), and records the sign-in the
 * same way for each.
 */
class NativeTokenIssuer
{
    public function __construct(
        private readonly UserActivityLogger $activity,
        private readonly FamilyCountryInferenceService $countryInference,
    ) {}

    public function issue(User $user, Request $request): string
    {
        $tokenName = $request->input('device_id')
            ? 'mobile-'.$request->input('device_id')
            : 'mobile';

        $token = $user->createToken($tokenName)->plainTextToken;

        $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        $this->activity->record($user, $request, 'app');

        $this->countryInference->applyToUserFamily(
            $request,
            $user,
            $request->header('X-User-Timezone'),
            app()->getLocale(),
        );

        return $token;
    }
}
