<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the API response language from Accept-Language for the native app,
 * so validation and error messages match the app's language. For a signed-in
 * user it also remembers the language, because push notifications are written
 * in `last_locale` and the native app never passes through the web SetLocale.
 *
 * Only requests from the native v2 app (the `X-HML-Client` header) are
 * touched. The Chrome extension and the v1 Siri shortcuts send their browser
 * or device language too, and letting them rewrite `last_locale` would flip
 * the push language back and forth against the web.
 */
class ApiLocale
{
    public const CLIENT_HEADER = 'X-HML-Client';

    public const NATIVE_CLIENT_PREFIX = 'HoldMyLemonadeNative/';

    private const SUPPORTED = ['en', 'lt', 'de'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isNativeApp($request)) {
            return $next($request);
        }

        $locale = $this->preferredLocale($request);

        if ($locale) {
            app()->setLocale($locale);

            $user = $request->user('sanctum');
            if ($user && $user->last_locale !== $locale) {
                $user->forceFill(['last_locale' => $locale])->saveQuietly();
            }
        }

        return $next($request);
    }

    private function isNativeApp(Request $request): bool
    {
        return str_starts_with((string) $request->header(self::CLIENT_HEADER), self::NATIVE_CLIENT_PREFIX);
    }

    private function preferredLocale(Request $request): ?string
    {
        if (! $request->headers->has('Accept-Language')) {
            return null;
        }

        foreach ($request->getLanguages() as $language) {
            $primary = strtolower(strtok(str_replace('_', '-', $language), '-'));
            if (in_array($primary, self::SUPPORTED, true)) {
                return $primary;
            }
        }

        return null;
    }
}
