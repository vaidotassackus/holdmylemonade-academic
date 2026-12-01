<?php

$appUrl = (string) config('app.url');
$rpId = env('PASSKEY_RP_ID') ?: (parse_url($appUrl, PHP_URL_HOST) ?: 'localhost');
$rpName = env('PASSKEY_RP_NAME') ?: config('app.name', 'Hold My Lemonade');
$rawAllowedOrigins = env('PASSKEY_ALLOWED_ORIGINS') ?: $appUrl;

return [
    'rp_id' => (string) $rpId,
    'rp_name' => (string) $rpName,
    'allowed_origins' => array_values(array_filter(array_map(
        static fn (string $origin) => rtrim(trim($origin), '/'),
        explode(',', (string) $rawAllowedOrigins)
    ))),
    'challenge_timeout_seconds' => (int) env('PASSKEY_CHALLENGE_TIMEOUT', 300),
];
