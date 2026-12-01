<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;

class UserActivityLogger
{
    public function record(User $user, Request $request, ?string $source = null): void
    {
        try {
            UserActivityLog::create([
                'user_id' => $user->id,
                'family_id' => $user->family_id,
                'source' => in_array($source, ['app', 'web', 'api'], true)
                    ? $source
                    : $this->source($request, $user),
                'occurred_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('user_activity_log.failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function source(Request $request, User $user): string
    {
        $client = strtolower(trim((string) $request->header('X-HML-Client')));
        if (in_array($client, ['app', 'web', 'api'], true)) {
            return $client;
        }

        $querySource = strtolower((string) $request->query('hml_source', ''));
        if ($querySource === 'native_app' || str_ends_with($querySource, '_app')) {
            return 'app';
        }

        if (
            $request->header('X-Device-Token')
            || preg_match('/HoldMyLemonadeApp\/(?:ios|android)/i', (string) $request->userAgent())
        ) {
            return 'app';
        }

        $accessToken = $user->currentAccessToken();
        $tokenName = $accessToken instanceof PersonalAccessToken ? $accessToken->name : null;
        if (is_string($tokenName) && str_starts_with($tokenName, 'mobile')) {
            return 'app';
        }

        if (is_string($tokenName) && str_starts_with($tokenName, 'chrome-extension-')) {
            return 'web';
        }

        return $request->is('api/*') ? 'api' : 'web';
    }
}
