<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DemoMode
{
    /**
     * Handle an incoming request.
     *
     * Blocks all mutating HTTP methods (POST, PUT, PATCH, DELETE) when in demo mode,
     * except for explicitly allowed paths (exit demo, logout, locale switch).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $isDemoSession = $request->hasSession() && $request->session()->get('demo_mode');
        if (! $isDemoSession && ! $request->user()?->isDemo()) {
            return $next($request);
        }

        // Allow safe methods (read-only)
        $allowedMethods = ['GET', 'HEAD', 'OPTIONS'];

        // Allow specific paths even for mutating methods
        $allowedPaths = [
            'demo/exit',
            'logout',
            'api/v1/auth/logout',
        ];

        if (! in_array($request->method(), $allowedMethods)) {
            $path = $request->path();
            $isAllowed = in_array($path, $allowedPaths, true);

            if (! $isAllowed) {
                // Return JSON response for AJAX/Inertia requests
                if ($request->wantsJson() || $request->header('X-Inertia')) {
                    return response()->json([
                        'message' => 'demo_blocked',
                    ], 403);
                }

                // Redirect back with error for regular requests
                return back()->with('error', __('demo.blocked'));
            }
        }

        return $next($request);
    }
}
