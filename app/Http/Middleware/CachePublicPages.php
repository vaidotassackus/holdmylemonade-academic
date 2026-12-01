<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Add browser caching headers for public (guest) pages.
 * Logged-in users always get fresh content.
 */
class CachePublicPages
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Only cache GET requests for guests on successful HTML responses
        if (
            $request->isMethod('GET')
            && ! $request->user()
            && $response->isSuccessful()
            && ! $response->headers->has('Cache-Control')
        ) {
            $response->headers->set('Cache-Control', 'public, max-age=300, s-maxage=3600, stale-while-revalidate=86400');
        }

        return $response;
    }
}
