<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_session_cookie_is_host_only(): void
    {
        $this->assertNull(config('session.domain'));

        $response = $this->get('/login');
        $sessionCookie = collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

        $this->assertNotNull($sessionCookie);
        $this->assertNull($sessionCookie->getDomain());
    }

    public function test_production_html_uses_nonce_based_content_security_policy(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $response = $this->get('/');
        $response->assertOk();

        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertNotSame('', $policy);
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("base-uri 'none'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("script-src-attr 'none'", $policy);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
        $this->assertMatchesRegularExpression("/script-src [^;]*'nonce-[A-Za-z0-9]+'/", $policy);

        preg_match("/'nonce-([^']+)'/", $policy, $matches);
        $this->assertNotEmpty($matches[1] ?? null);
        $this->assertStringContainsString('nonce="'.$matches[1].'"', $response->getContent());
        $this->assertStringContainsString(
            'meta name="csp-nonce" content="'.$matches[1].'"',
            $response->getContent()
        );
    }

    public function test_legacy_domain_cookies_are_expired_once_during_host_only_migration(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.url' => 'https://holdmylemonade.com']);
        $legacyPayloadCookie = 'legacySessionPayloadCookie1234567890';

        $response = $this
            ->withServerVariables(['HTTPS' => 'on'])
            ->withCookie(config('session.cookie'), $legacyPayloadCookie)
            ->get('https://holdmylemonade.com/login');

        $domainCookies = collect($response->headers->getCookies())
            ->filter(fn ($cookie) => $cookie->getDomain() === '.holdmylemonade.com')
            ->keyBy(fn ($cookie) => $cookie->getName());

        $this->assertTrue($domainCookies->has(config('session.cookie')));
        $this->assertTrue($domainCookies->has('XSRF-TOKEN'));
        $this->assertTrue($domainCookies->has('hml_locale'));
        $this->assertTrue($domainCookies->has($legacyPayloadCookie));
        $this->assertLessThan(time(), $domainCookies->get(config('session.cookie'))->getExpiresTime());

        $migrationCookie = collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === '__Host-hml-cookie-scope-v1');

        $this->assertNotNull($migrationCookie);
        $this->assertNull($migrationCookie->getDomain());
        $this->assertTrue($migrationCookie->isSecure());
        $this->assertTrue($migrationCookie->isHttpOnly());
    }

    public function test_cookie_scope_migration_marker_prevents_repeating_cleanup_headers(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.url' => 'https://holdmylemonade.com']);

        $response = $this
            ->withServerVariables(['HTTPS' => 'on'])
            ->withUnencryptedCookie('__Host-hml-cookie-scope-v1', '1')
            ->get('https://holdmylemonade.com/login');

        $domainCookies = collect($response->headers->getCookies())
            ->filter(fn ($cookie) => $cookie->getDomain() === '.holdmylemonade.com');

        $this->assertCount(0, $domainCookies);
    }

    public function test_cookie_scope_migration_waits_for_a_replacement_web_session_cookie(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.url' => 'https://holdmylemonade.com']);

        Route::middleware('api')->get('/_security-api-test', fn () => response()->json(['ok' => true]));

        $response = $this
            ->withServerVariables(['HTTPS' => 'on'])
            ->withCookie(config('session.cookie'), 'legacySessionPayloadCookie1234567890')
            ->get('https://holdmylemonade.com/_security-api-test');

        $cookies = collect($response->headers->getCookies());

        $this->assertFalse($cookies->contains(
            fn ($cookie) => $cookie->getDomain() === '.holdmylemonade.com'
        ));
        $this->assertFalse($cookies->contains(
            fn ($cookie) => $cookie->getName() === '__Host-hml-cookie-scope-v1'
        ));
    }

    public function test_existing_stricter_content_security_policy_is_preserved(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        Route::get('/_security-headers-test', fn () => response(
            '<!doctype html><html><body>ok</body></html>',
            200,
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Security-Policy' => "default-src 'none'",
            ]
        ));

        $response = $this->get('/_security-headers-test');

        $response->assertOk();
        $response->assertHeader('Content-Security-Policy', "default-src 'none'");
    }
}
