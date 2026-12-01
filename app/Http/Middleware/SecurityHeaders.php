<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    private const HOST_COOKIE_MIGRATION = '__Host-hml-cookie-scope-v1';

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        /** @var Response $response */
        $response = $next($request);

        if ($request->is('family-media/*', 'storage/avatars*', 'storage/evidence*')) {
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $response->headers->set(
            'Permissions-Policy',
            'accelerometer=(), camera=(), geolocation=(), gyroscope=(), microphone=(), payment=(), usb=()'
        );

        if (app()->environment('production') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (app()->environment('production')) {
            $this->expireLegacyDomainCookies($request, $response);
        }

        if (
            app()->environment('production')
            && $this->isHtmlResponse($response)
            && ! $response->headers->has('Content-Security-Policy')
        ) {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($nonce));
        }

        return $response;
    }

    private function isHtmlResponse(Response $response): bool
    {
        $contentType = strtolower((string) $response->headers->get('Content-Type'));

        return str_contains($contentType, 'text/html');
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "base-uri 'none'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            "script-src 'self' 'nonce-{$nonce}' https://www.googletagmanager.com https://www.googleadservices.com https://googleads.g.doubleclick.net https://*.googlesyndication.com https://cct.google https://connect.facebook.net https://holdmy.io",
            "script-src-attr 'none'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:",
            "connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com https://*.google.com https://*.googleadservices.com https://*.googlesyndication.com https://*.doubleclick.net https://*.lottiefiles.com https://cct.google https://graph.facebook.com https://www.facebook.com https://connect.facebook.net https://holdmy.io",
            "frame-src 'self' https://*.stripe.com",
            "media-src 'self'",
            "manifest-src 'self'",
            "worker-src 'self' blob:",
            "child-src 'self' blob:",
            'upgrade-insecure-requests',
        ]);
    }

    private function expireLegacyDomainCookies(Request $request, Response $response): void
    {
        if (
            ! $request->isSecure()
            || $request->cookie(self::HOST_COOKIE_MIGRATION) === '1'
            || ! $this->hasReplacementHostOnlySessionCookie($response)
        ) {
            return;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (! is_string($appHost) || $appHost === '' || $request->getHost() !== $appHost) {
            return;
        }

        $cookieNames = [
            (string) config('session.cookie'),
            'XSRF-TOKEN',
            'hml_locale',
        ];
        $sessionPayloadCookie = $request->cookie((string) config('session.cookie'));
        if (is_string($sessionPayloadCookie) && preg_match('/^[A-Za-z0-9_-]{20,128}$/', $sessionPayloadCookie)) {
            $cookieNames[] = $sessionPayloadCookie;
        }

        foreach (array_unique(array_filter($cookieNames)) as $cookieName) {
            $response->headers->setCookie(
                Cookie::create($cookieName)
                    ->withValue('')
                    ->withExpires(new \DateTimeImmutable('-1 year'))
                    ->withPath('/')
                    ->withDomain('.'.$appHost)
                    ->withSecure(true)
                    ->withHttpOnly($cookieName !== 'XSRF-TOKEN')
                    ->withSameSite(Cookie::SAMESITE_LAX)
            );
        }

        $response->headers->setCookie(
            Cookie::create(self::HOST_COOKIE_MIGRATION)
                ->withValue('1')
                ->withExpires(new \DateTimeImmutable('+1 year'))
                ->withPath('/')
                ->withSecure(true)
                ->withHttpOnly(true)
                ->withSameSite(Cookie::SAMESITE_LAX)
        );
    }

    private function hasReplacementHostOnlySessionCookie(Response $response): bool
    {
        $sessionCookieName = (string) config('session.cookie');

        foreach ($response->headers->getCookies() as $cookie) {
            if (
                $cookie->getName() === $sessionCookieName
                && ($cookie->getDomain() === null || $cookie->getDomain() === '')
                && $cookie->getPath() === '/'
            ) {
                return true;
            }
        }

        return false;
    }
}
