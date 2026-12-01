<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class KidOnly
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user(); // sesija, ne sanctum

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login');
        }

        if ($user->role !== 'kid') {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Tik vaikas gali tai daryti.'], 403);
            }
            // Redirect parents to family goals, other roles to app
            $redirectTo = $user->role === 'parent' ? '/family-goals' : '/app';

            return redirect($redirectTo)->with('error', __('auth.kidOnly'));
        }

        return $next($request);
    }
}
