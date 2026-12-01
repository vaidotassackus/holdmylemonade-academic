<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->authenticateSessions();
        $middleware->encryptCookies(except: [
            '__Host-hml-cookie-scope-v1',
            'hml_meta_consent',
            '_fbp',
            '_fbc',
        ]);
        $middleware->validateCsrfTokens(except: [
            'auth/webview/complete',
        ]);

        $middleware->append(\App\Http\Middleware\MeasureRequestPerformance::class);
        $middleware->append(\App\Http\Middleware\LogOAuthFlow::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\CachePublicPages::class);
        $middleware->append(\App\Http\Middleware\TouchUserLastSeen::class);
        $middleware->append(\App\Http\Middleware\InvalidateDashboardCache::class);

        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\CaptureMarketingAttribution::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\DemoMode::class,
            \App\Http\Middleware\ShareSeoWithBlade::class,
        ]);

        $middleware->api(append: [
            \App\Http\Middleware\DemoMode::class,
            \App\Http\Middleware\ApiLocale::class,
        ]);
        $middleware->appendToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \App\Http\Middleware\DemoMode::class,
        );

        $middleware->alias([
            'touch_device_token' => \App\Http\Middleware\TouchDeviceToken::class,
        ]);
    })
    ->withProviders([
        App\Providers\AuthServiceProvider::class,
    ])
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
