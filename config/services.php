<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'ga' => [
        'measurement_id' => env('SERVICES_GA_MEASUREMENT_ID'),
    ],
    'meta' => [
        'pixel_id' => env('META_PIXEL_ID'),
        'dataset_id' => env('META_DATASET_ID', env('META_PIXEL_ID')),
        'access_token' => env('META_CONVERSIONS_API_ACCESS_TOKEN'),
        'test_event_code' => env('META_TEST_EVENT_CODE'),
        'graph_version' => env('META_GRAPH_VERSION', 'v25.0'),
        'capi_enabled' => env('META_CAPI_ENABLED', true),
    ],
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'pricing_table_id' => env('STRIPE_PRICING_TABLE_ID'),
        'price_id_monthly' => env('STRIPE_PRICE_ID_MONTHLY'),
        'price_id_yearly' => env('STRIPE_PRICE_ID_YEARLY'),
    ],
    'revenuecat' => [
        'webhook_secret' => env('REVENUECAT_WEBHOOK_SECRET'),
    ],
    'firebase' => [
        'service_account' => env('FIREBASE_SERVICE_ACCOUNT'),
        'project_id' => env('FIREBASE_PROJECT_ID'),
    ],
    'admin_notifications' => [
        'email' => env('ADMIN_EMAIL'),
        'timezone' => env('ADMIN_TIMEZONE', 'Europe/Vilnius'),
    ],
    'weekly_goal_rankings' => [
        'timezone' => env('WEEKLY_GOAL_RANKINGS_TIMEZONE', env('ADMIN_TIMEZONE', 'Europe/Vilnius')),
    ],

    // Sign in with Apple from the native app: the bundle ids an identity
    // token may be issued for.
    'apple' => [
        'client_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('APPLE_CLIENT_IDS', 'com.holdmylemonade.app'))))),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

];
