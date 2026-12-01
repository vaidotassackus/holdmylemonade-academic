<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, ?string $role = null) // 👈 parametras neprivalomas
    {
        // Jei middleware pritaikytas be parametro, tiesiog praleidžiam (apsauga nuo netyčinio įtraukimo į grupes)
        if ($role === null) {
            return $next($request);
        }

        if (! $request->user() || $request->user()->role !== $role) {
            abort(403);
        }

        return $next($request);
    }
}
