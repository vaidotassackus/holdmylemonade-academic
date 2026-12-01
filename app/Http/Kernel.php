<?php

namespace App\Http;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KidOnly;
use App\Http\Middleware\ParentOnly;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TouchDeviceToken;
use App\Http\Middleware\UnderConstruction;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

class Kernel extends HttpKernel
{
    /**
     * Global middleware.
     */
    protected $middleware = [
        PreventRequestsDuringMaintenance::class,
        HandleCors::class,
        ValidatePostSize::class,
        ConvertEmptyStringsToNull::class,
    ];

    /**
     * Middleware grupės.
     */
    protected $middlewareGroups = [
        'web' => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,

            // 👇 Vienintelis locale middleware
            SetLocale::class,

            VerifyCsrfToken::class,
            SubstituteBindings::class,
            HandleInertiaRequests::class,
        ],

        'api' => [
            EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            SubstituteBindings::class,
        ],
    ];

    /**
     * Middleware aliasai (naudojami routes'e).
     */
    protected $middlewareAliases = [
        'auth' => Authenticate::class,
        'verified' => EnsureEmailIsVerified::class,

        'under_construction' => UnderConstruction::class,
        'kid' => KidOnly::class,
        'parent' => ParentOnly::class,
        'touch_device_token' => TouchDeviceToken::class,

        'KidOnly' => KidOnly::class,
        'ParentOnly' => ParentOnly::class,
    ];
}
