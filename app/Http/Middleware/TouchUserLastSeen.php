<?php

namespace App\Http\Middleware;

use App\Services\UserActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TouchUserLastSeen
{
    private const TOUCH_INTERVAL_MINUTES = 5;

    public function __construct(private readonly UserActivityLogger $activityLogger) {}

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        try {
            $user = $request->user();

            if ($user && (! $user->last_seen_at || $user->last_seen_at->lt(now()->subMinutes(self::TOUCH_INTERVAL_MINUTES)))) {
                $user->forceFill(['last_seen_at' => now()])->saveQuietly();
                $this->activityLogger->record($user, $request);
            }
        } catch (\Throwable $e) {
            Log::warning('touch_user_last_seen.failed', ['error' => $e->getMessage()]);
        }

        return $response;
    }
}
