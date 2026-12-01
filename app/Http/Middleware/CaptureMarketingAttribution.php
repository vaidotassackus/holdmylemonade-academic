<?php

namespace App\Http\Middleware;

use App\Support\GrowthLanding;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureMarketingAttribution
{
    public const SESSION_KEY = 'marketing_attribution';

    private const QUERY_KEYS = [
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
        'utm_id',
        'fbclid',
        'hml_campaign',
        'hml_angle',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && in_array($request->query('entry'), ['article_routine', 'smart_goal_generator', 'home'], true)) {
            $request->session()->put('growth_entry_point', $request->query('entry'));
        }

        if ($request->hasSession() && $this->hasMarketingSignal($request)) {
            $touch = $this->buildTouch($request);
            $existing = $request->session()->get(self::SESSION_KEY, []);

            $request->session()->put(self::SESSION_KEY, [
                'first_touch' => $existing['first_touch'] ?? $touch,
                'latest_touch' => $touch,
            ]);
        }

        $response = $next($request);
        GrowthLanding::remember($request, $response);

        return $response;
    }

    public static function current(Request $request): array
    {
        $value = $request->hasSession()
            ? $request->session()->get(self::SESSION_KEY, [])
            : [];

        return is_array($value) ? $value : [];
    }

    private function hasMarketingSignal(Request $request): bool
    {
        foreach (self::QUERY_KEYS as $key) {
            if ($request->filled($key)) {
                return true;
            }
        }

        return false;
    }

    private function buildTouch(Request $request): array
    {
        $query = [];
        foreach (self::QUERY_KEYS as $key) {
            $value = $request->query($key);
            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $query[$key] = mb_substr(trim($value), 0, 180);
        }

        $fbclid = $query['fbclid'] ?? null;

        return array_filter([
            'captured_at' => now()->toIso8601String(),
            'landing_path' => '/'.ltrim($request->path(), '/'),
            'query' => $query,
            'referrer_host' => $this->referrerHost((string) $request->headers->get('referer', '')),
            'fbc' => is_string($fbclid) && $fbclid !== ''
                ? 'fb.1.'.(int) round(microtime(true) * 1000).'.'.$fbclid
                : null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function referrerHost(string $referrer): ?string
    {
        if ($referrer === '') {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        return is_string($host) && $host !== ''
            ? mb_substr($host, 0, 120)
            : null;
    }
}
