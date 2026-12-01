<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePrivateMedia
{
    public function handle(Request $request, Closure $next): Response
    {
        // Keep the default web guard: AuthenticateSession needs a SessionGuard.
        // Sanctum validates bearer expiry/revocation without replacing that guard.
        $user = Auth::guard('web')->user() ?? Auth::guard('sanctum')->user();
        abort_unless($user, 401);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
