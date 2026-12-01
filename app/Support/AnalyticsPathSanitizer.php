<?php

namespace App\Support;

class AnalyticsPathSanitizer
{
    public static function sanitize(string $value): string
    {
        $parts = parse_url($value);
        if ($parts === false) {
            return '/';
        }

        $path = (string) ($parts['path'] ?? '/');
        $path = preg_replace('#^/reset-password/[^/?\#]+#i', '/reset-password/:token', $path) ?? $path;
        $path = preg_replace('#^/verify-email/[^/?\#]+/[^/?\#]+#i', '/verify-email/:id/:hash', $path) ?? $path;

        $query = [];
        parse_str((string) ($parts['query'] ?? ''), $query);
        $query = array_filter(
            $query,
            fn ($key) => ! self::isSensitiveQueryKey((string) $key),
            ARRAY_FILTER_USE_KEY,
        );

        $origin = '';
        if (isset($parts['host'])) {
            $origin = ($parts['scheme'] ?? 'https').'://'.$parts['host'];
            if (isset($parts['port'])) {
                $origin .= ':'.$parts['port'];
            }
        }

        $queryString = http_build_query($query);

        return $origin.$path.($queryString !== '' ? '?'.$queryString : '');
    }

    public static function shouldSanitizeParameter(string $key): bool
    {
        return preg_match('/(?:path|location|url|href)$/i', $key) === 1;
    }

    private static function isSensitiveQueryKey(string $key): bool
    {
        $normalized = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $key) ?? $key;
        $normalized = preg_replace('/[^a-z0-9]+/i', '_', $normalized) ?? $normalized;

        return preg_match(
            '/(?:^|_)(?:token|code|state|signature|email|hash|password|challenge|verification|invite|invitation|ref|expires)(?:_|$)/i',
            $normalized,
        ) === 1;
    }
}
