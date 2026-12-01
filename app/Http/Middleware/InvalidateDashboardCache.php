<?php

namespace App\Http\Middleware;

use App\Services\DashboardCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InvalidateDashboardCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        // Also cover query-builder mutations, which do not dispatch model events.
        if (! $request->isMethodSafe() && $response->getStatusCode() < 400
            && ! $request->routeIs('activity.heartbeat', 'analytics.*')) {
            app(DashboardCache::class)->invalidate((int) $request->user()?->family_id);
        }

        return $response;
    }
}
