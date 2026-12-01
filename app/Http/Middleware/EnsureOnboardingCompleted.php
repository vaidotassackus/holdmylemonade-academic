<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnboardingCompleted
{
    /**
     * Routes that should not trigger onboarding redirect.
     */
    protected array $excludedRoutes = [
        'onboarding',
        'onboarding.*',
        'analytics.events.*',
        'dashboard',
        'logout',
        'login',
        'register',
        'password.*',
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // No user = let other middleware handle it
        if (! $user) {
            return $next($request);
        }

        // Skip onboarding for demo users
        if (session('demo_mode')) {
            return $next($request);
        }

        // Check if current route is excluded
        $currentRoute = $request->route()?->getName();
        if ($currentRoute && $this->isExcludedRoute($currentRoute)) {
            return $next($request);
        }

        // Also exclude onboarding URLs directly
        if (str_starts_with($request->path(), 'onboarding')) {
            return $next($request);
        }

        // If user needs onboarding, redirect them
        if ($user->needsOnboarding()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Onboarding required',
                    'redirect' => '/onboarding',
                ], 302);
            }

            return redirect('/onboarding');
        }

        return $next($request);
    }

    /**
     * Check if the route is excluded from onboarding redirect.
     */
    protected function isExcludedRoute(string $routeName): bool
    {
        foreach ($this->excludedRoutes as $pattern) {
            if ($routeName === $pattern) {
                return true;
            }

            // Handle wildcard patterns like 'onboarding.*'
            if (str_ends_with($pattern, '.*')) {
                $prefix = substr($pattern, 0, -2);
                if (str_starts_with($routeName, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }
}
