<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | "web": sesijoms (Inertia/SPA per web sesiją).
    | "sanctum": API prieigai, jei vėliau naudosite asmeninius tokenus.
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        'sanctum' => [
            'driver' => 'sanctum',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | Eloquent naudotojų šaltinis (User modelis).
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', App\Models\User::class),
        ],
        // Alternatyva per DB lentelę (nenaudojama):
        // 'users' => [
        //     'driver' => 'database',
        //     'table'  => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | Slaptažodžių atstatymo nustatymai.
    | - "table": lentelė tokenams
    | - "expire": tokeno galiojimas minutėmis (pvz., 60)
    | - "throttle": kas kiek sek. leidžiama generuoti naują tokeną
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Laikas (sekundėmis) iki kol bus paprašyta pakartotinai patvirtinti
    | slaptažodį (numatytai ~3 val.).
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | Native OAuth Compatibility
    |--------------------------------------------------------------------------
    |
    | Current iOS builds use a PKCE-like challenge bound to the native OAuth
    | state. Keep the legacy bridge fallback enabled until deployed builds
    | without a challenge have aged out, then disable it or set a sunset.
    |
    */

    'native_oauth' => [
        'allow_legacy_unbound' => env('NATIVE_AUTH_ALLOW_LEGACY_UNBOUND', true),
        'allow_legacy_ios_without_challenge' => env(
            'NATIVE_OAUTH_ALLOW_LEGACY_IOS_WITHOUT_CHALLENGE',
            true
        ),
        'legacy_ios_without_challenge_until' => env(
            'NATIVE_OAUTH_LEGACY_IOS_WITHOUT_CHALLENGE_UNTIL'
        ),
    ],

];
