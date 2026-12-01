<?php

namespace App\Services;

use App\Models\LiveActivityToken;
use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Support\Facades\DB;

class DeviceTokenService
{
    public function register(User $user, array $attributes): UserDeviceToken
    {
        $token = (string) ($attributes['token'] ?? '');

        if ($token === '') {
            throw new \InvalidArgumentException('Device token is required.');
        }

        return DB::transaction(function () use ($user, $attributes, $token): UserDeviceToken {
            UserDeviceToken::query()
                ->where('token', $token)
                ->where('user_id', '!=', $user->id)
                ->delete();

            $values = [
                'platform' => $attributes['platform'],
                'device_id' => $attributes['device_id'] ?? null,
                'app_version' => $attributes['app_version'] ?? null,
                'last_used_at' => now(),
            ];

            // Only the native iOS app sends this one; a client that does
            // not know it must not wipe what is stored.
            if (! empty($attributes['streak_activity_start_token'])) {
                $values['streak_activity_start_token'] = $attributes['streak_activity_start_token'];
            }

            return UserDeviceToken::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'token' => $token,
                ],
                $values
            );
        });
    }

    /**
     * A Live Activity appeared on this phone: keep the token that updates
     * or ends it. Null when the phone is not registered to this user.
     */
    public function registerLiveActivity(User $user, string $deviceToken, string $activityToken, string $activity, ?int $subjectUserId = null): ?LiveActivityToken
    {
        $device = UserDeviceToken::query()
            ->where('user_id', $user->id)
            ->where('token', $deviceToken)
            ->first();

        if (! $device) {
            return null;
        }

        return LiveActivityToken::query()->updateOrCreate(
            ['token' => $activityToken],
            ['user_device_token_id' => $device->id, 'activity' => $activity, 'subject_user_id' => $subjectUserId]
        );
    }

    public function touch(User $user, string $token): int
    {
        return UserDeviceToken::query()
            ->where('user_id', $user->id)
            ->where('token', $token)
            ->update(['last_used_at' => now()]);
    }

    public function unregister(User $user, string $token): int
    {
        return UserDeviceToken::query()
            ->where('user_id', $user->id)
            ->where('token', $token)
            ->delete();
    }
}
