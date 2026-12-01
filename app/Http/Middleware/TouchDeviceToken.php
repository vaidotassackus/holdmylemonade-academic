<?php

namespace App\Http\Middleware;

use App\Services\DeviceTokenService;
use App\Services\FamilyCountryInferenceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TouchDeviceToken
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        try {
            $user = $request->user();
            $deviceToken = $request->header('X-Device-Token') ?? $request->input('device_token');
            $timezone = $request->header('X-User-Timezone') ?? $request->input('timezone');

            if ($user && $deviceToken) {
                app(DeviceTokenService::class)->touch($user, $deviceToken);
            }

            if ($user && $timezone && $this->isValidTimezone($timezone) && $user->timezone !== $timezone) {
                $user->forceFill(['timezone' => $timezone])->save();
            }

            if ($user) {
                app(FamilyCountryInferenceService::class)->applyToUserFamily($request, $user, $timezone, app()->getLocale());
            }
        } catch (\Throwable $e) {
            Log::warning('touch_device_token.failed', ['error' => $e->getMessage()]);
        }

        return $response;
    }

    private function isValidTimezone(string $timezone): bool
    {
        return in_array($timezone, \DateTimeZone::listIdentifiers(), true);
    }
}
