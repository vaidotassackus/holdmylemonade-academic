<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UnderConstruction
{
    /**
     * Leisti šiuos kelius visada (public landing + auth puslapiai).
     */
    protected array $whitelist = [
        '/', '/login', '/register', '/forgot-password', '/reset-password',
        '/email/verify', '/verify-email', '/logout',
    ];

    public function handle(Request $request, Closure $next)
    {
        // Veikia tik PRODUCTION (nebent lokaliai UC_FORCE=true + patikrinta maršrute '/')
        if (! app()->environment('production')) {
            return $next($request);
        }

        // Toliau veikia tik jei įjungtas flag'as
        if (! config('app.under_construction')) {
            return $next($request);
        }

        // Leisti home/login/register
        if ($this->isWhitelisted($request)) {
            return $next($request);
        }

        // Blokuoti svečius ir vaikus
        if (! $request->user() || $request->user()->role === 'kid') {
            return Inertia::render('UnderConstruction');
        }

        // Tėvams ar kitiems leidžiam
        return $next($request);
    }

    protected function isWhitelisted(Request $request): bool
    {
        $path = '/'.ltrim($request->path(), '/');

        return in_array($path, $this->whitelist, true);
    }
}
