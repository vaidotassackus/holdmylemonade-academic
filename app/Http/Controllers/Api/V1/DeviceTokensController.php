<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LiveActivityToken;
use App\Models\User;
use App\Services\DeviceTokenService;
use App\Services\FamilyCountryInferenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DeviceTokensController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'token' => ['nullable', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'in:ios,android'],
            'device_token' => ['nullable', 'string', 'max:512'],
            'device_platform' => ['nullable', 'string', 'in:ios,android'],
            'device_id' => ['nullable', 'string', 'max:255'],
            'app_version' => ['nullable', 'string', 'max:50'],
            'timezone' => ['nullable', 'timezone'],
            'streak_activity_start_token' => ['nullable', 'string', 'max:512', 'regex:/^[0-9a-fA-F]+$/'],
        ]);

        $data['token'] = $data['token'] ?? $data['device_token'] ?? null;
        $data['platform'] = $data['platform'] ?? $data['device_platform'] ?? null;

        if (! $data['token'] || ! $data['platform']) {
            return response()->json([
                'message' => 'Missing device token or platform.',
                'errors' => [
                    'token' => ['Token and platform are required.'],
                ],
            ], 422);
        }

        Log::info('Device token registration attempt.', [
            'user_id' => $request->user()?->id,
            'platform' => $data['platform'] ?? null,
            'device_id' => $data['device_id'] ?? null,
            'app_version' => $data['app_version'] ?? null,
            'token_prefix' => isset($data['token']) ? substr($data['token'], 0, 12) : null,
        ]);

        app(DeviceTokenService::class)->register($request->user(), $data);

        if (! empty($data['timezone']) && $request->user()?->timezone !== $data['timezone']) {
            $request->user()->forceFill(['timezone' => $data['timezone']])->save();
        }

        app(FamilyCountryInferenceService::class)->applyToUserFamily(
            $request,
            $request->user(),
            $data['timezone'] ?? null,
            app()->getLocale(),
        );

        return response()->json(['ok' => true]);
    }

    /**
     * The native iOS app reports a Live Activity that is now on the lock
     * screen (started by the app or by our push), so the server can end it
     * when the streak is safe or the day is over.
     */
    public function liveActivity(Request $request)
    {
        $data = $request->validate([
            'device_token' => ['required', 'string', 'max:512'],
            'activity_token' => ['required', 'string', 'max:512', 'regex:/^[0-9a-fA-F]+$/'],
            'activity' => ['nullable', 'string', 'in:'.LiveActivityToken::ACTIVITY_STREAK],
            // On a parent's phone: the kid whose streak it counts down.
            'kid_id' => ['nullable', 'integer'],
        ]);

        $kidId = $data['kid_id'] ?? null;
        if ($kidId !== null && ! $this->isKidOfFamily($request->user(), $kidId)) {
            return response()->json([
                'message' => 'This kid is not in your family.',
                'errors' => ['kid_id' => ['This kid is not in your family.']],
            ], 422);
        }

        $stored = app(DeviceTokenService::class)->registerLiveActivity(
            $request->user(),
            $data['device_token'],
            $data['activity_token'],
            $data['activity'] ?? LiveActivityToken::ACTIVITY_STREAK,
            $kidId,
        );

        if (! $stored) {
            return response()->json([
                'message' => 'This device is not registered for this account.',
                'errors' => ['device_token' => ['Register the device token first.']],
            ], 422);
        }

        return response()->json(['ok' => true]);
    }

    private function isKidOfFamily(User $user, int $kidId): bool
    {
        return $user->role === 'parent'
            && $user->family_id !== null
            && User::query()
                ->whereKey($kidId)
                ->where('family_id', $user->family_id)
                ->where('role', 'kid')
                ->exists();
    }
}
