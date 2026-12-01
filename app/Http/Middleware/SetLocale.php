<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Valid locales supported by the application.
     */
    private const VALID_LOCALES = ['en', 'lt', 'de'];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1) First priority: detect from URL path (for SEO pages)
        $lang = $this->detectLocaleFromPath($request->path());

        // 2) If not from URL, check session
        if (! $this->isValidLocale($lang)) {
            $lang = session('locale');
        }

        // 3) If still not valid, use authenticated user preference
        if (! $this->isValidLocale($lang)) {
            $lang = $this->normalizeLocale($request->user()?->last_locale);
        }

        // 4) If still not valid, use persisted locale cookie
        if (! $this->isValidLocale($lang)) {
            $lang = $this->normalizeLocale($request->cookie('hml_locale'));
        }

        // 5) If still not valid, use Accept-Language or fallback
        if (! $this->isValidLocale($lang)) {
            $pref = $request->getPreferredLanguage(self::VALID_LOCALES);
            $lang = $pref ?: config('app.fallback_locale', 'en');
        }

        // 6) Store in session/cookie and set app locale
        session(['locale' => $lang]);
        if ($request->cookie('hml_locale') !== $lang) {
            cookie()->queue(cookie()->forever('hml_locale', $lang));
        }
        app()->setLocale($lang);

        return $next($request);
    }

    /**
     * Detect locale from URL path.
     */
    private function detectLocaleFromPath(string $path): ?string
    {
        // LT pages have /lt prefix
        if (preg_match('#^lt(/|$)#', $path)) {
            return 'lt';
        }

        // DE pages have /de prefix
        if (preg_match('#^de(/|$)#', $path)) {
            return 'de';
        }

        // Root path should not force EN for authenticated app users.
        // Locale will be resolved from session/user preference/cookie.
        if ($path === '' || $path === '/') {
            return null;
        }

        // Check if this is a known EN static page
        $pages = config('static-pages.pages');
        if ($pages) {
            foreach ($pages as $pageConfig) {
                if (isset($pageConfig['en']['slug']) && $pageConfig['en']['slug'] === $path) {
                    return 'en';
                }
            }
        }

        // Known EN article routes (no locale prefix)
        if ($path === 'learn' || str_starts_with($path, 'learn/')) {
            return 'en';
        }

        // Known EN campaign landing routes (localized variants use /lt and /de).
        if ($path === 'meta' || str_starts_with($path, 'meta/')) {
            return 'en';
        }

        return null;
    }

    private function isValidLocale(?string $lang): bool
    {
        return in_array($lang, self::VALID_LOCALES, true);
    }

    private function normalizeLocale(?string $lang): ?string
    {
        if (! is_string($lang) || $lang === '') {
            return null;
        }

        $normalized = strtolower(substr($lang, 0, 2));

        return in_array($normalized, self::VALID_LOCALES, true) ? $normalized : null;
    }
}
