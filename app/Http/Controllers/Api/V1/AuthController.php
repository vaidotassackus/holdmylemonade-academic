<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ApiLoginRequest;
use App\Services\DeviceTokenService;
use App\Services\NativeTokenIssuer;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function login(ApiLoginRequest $request)
    {
        $user = $request->authenticate();

        $token = app(NativeTokenIssuer::class)->issue($user, $request);

        $deviceToken = $request->input('device_token');
        if ($deviceToken) {
            app(DeviceTokenService::class)->register($user, [
                'token' => $deviceToken,
                'platform' => $request->input('device_platform'),
                'device_id' => $request->input('device_id'),
                'app_version' => $request->input('app_version'),
            ]);
        }

        return response()->json([
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function logout(Request $request)
    {
        $deviceToken = $request->header('X-Device-Token') ?? $request->input('device_token');
        if ($deviceToken) {
            app(DeviceTokenService::class)->unregister($request->user(), $deviceToken);
        }

        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }
}
