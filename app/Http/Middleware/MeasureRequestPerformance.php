<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class MeasureRequestPerformance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('performance.request_metrics')) {
            return $next($request);
        }

        $started = hrtime(true);
        $response = $next($request);
        $duration = (hrtime(true) - $started) / 1e6;
        $response->headers->set('Server-Timing', 'app;dur='.round($duration, 1));

        if ($duration >= config('performance.slow_request_ms', 1000)
            || mt_rand() / mt_getrandmax() < config('performance.request_sample', 0.05)) {
            try {
                Log::channel('performance')->info('http.performance', [
                    'route_name' => $request->route()?->getName() ?? 'unmatched',
                    'method' => $request->method(),
                    'status' => $response->getStatusCode(),
                    'duration_ms' => round($duration, 1),
                    'db_queries' => $request->attributes->get('performance.queries', 0),
                    'db_ms' => round($request->attributes->get('performance.db_ms', 0), 1),
                ]);
            } catch (\Throwable) {
                // Telemetry must never prevent a response.
            }
        }

        return $response;
    }
}
