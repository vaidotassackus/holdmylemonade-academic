<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ParentOnly
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user(); // sesijos useris

        // nėra prisijungimo per web sesiją
        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login');
        }

        // prisijungęs, bet ne "parent"
        if ($user->role !== 'parent') {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Tik tėvai gali tai daryti.'], 403);
            }
            // Redirect kids to their goals page, other roles to app
            $redirectTo = $user->role === 'kid' ? '/goals' : '/app';

            return redirect($redirectTo)->with('error', __('auth.parentOnly'));
        }

        return $next($request);
    }
}
