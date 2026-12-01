<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogOAuthFlow
{
    private const ROUTES = [
        'auth.google',
        'auth.google.callback',
        'auth.webview.bridge',
        'auth.webview.complete',
        'auth.webview.consume',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $route = $request->route()?->getName();
        if (! in_array($route, self::ROUTES, true)) {
            return $response;
        }

        // Never record URLs, query strings, cookies, codes, tokens, device
        // identifiers or user identifiers. Only fixed labels and booleans.
        $location = (string) $response->headers->get('Location', '');
        $destination = match (true) {
            $route === 'auth.google.callback' && $response->getStatusCode() === 200 => 'ios_completion_page',
            $location === 'holdmylemonade://oauth-complete' => 'ios_completion',
            parse_url($location, PHP_URL_HOST) === 'accounts.google.com' => 'google',
            parse_url($location, PHP_URL_PATH) === '/auth/webview/bridge' => 'https_bridge',
            parse_url($location, PHP_URL_PATH) === '/login' => 'login',
            $location !== '' => 'other_redirect',
            default => 'response',
        };
        $platform = $request->input('app');

        try {
            Log::info('oauth.flow', [
                'route' => $route,
                'status' => $response->getStatusCode(),
                'destination' => $destination,
                'platform' => in_array($platform, ['ios', 'android', 'web'], true) ? $platform : 'unspecified',
                'has_app_state' => $request->filled('app_state'),
                'has_app_challenge' => $request->filled('app_challenge'),
                'has_app_verifier' => $request->filled('app_verifier'),
            ]);
        } catch (\Throwable) {
            // Diagnostics must not prevent authentication.
        }

        return $response;
    }
}
