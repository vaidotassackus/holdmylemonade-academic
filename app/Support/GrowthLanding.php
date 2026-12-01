<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The first public page a guest opened in this session: its kind and its path.
 *
 * It answers "which article or tool brought this family" without any marketing
 * consent: no query string, no referrer and no click id are kept, only a path
 * of our own site. Campaign codes stay with FamilyCampaignAttributionRecorder
 * and its consent rule.
 */
class GrowthLanding
{
    public const SESSION_KEY = 'growth_landing';

    public const TYPES = ['home', 'article', 'article_index', 'tool', 'comparison', 'campaign_page', 'page'];

    public const MAX_PATH_LENGTH = 160;

    /** Static pages that are something to use, not something to read. */
    private const TOOL_PAGES = ['smart-goal-generator'];

    public static function typeForRoute(?string $routeName): ?string
    {
        if ($routeName === null || $routeName === '') {
            return null;
        }

        return match (true) {
            preg_match('/^home(\.[a-z]{2})?$/', $routeName) === 1 => 'home',
            str_starts_with($routeName, 'articles.show') => 'article',
            str_starts_with($routeName, 'articles.') => 'article_index',
            str_starts_with($routeName, 'ai-visibility.') => 'comparison',
            str_starts_with($routeName, 'meta-campaign.') => 'campaign_page',
            str_starts_with($routeName, 'static.') => in_array(explode('.', $routeName)[1] ?? '', self::TOOL_PAGES, true) ? 'tool' : 'page',
            default => null,
        };
    }

    /** Remember the landing once per session, for guests, on pages that rendered. */
    public static function remember(Request $request, Response $response): void
    {
        if (! $request->isMethod('GET') || ! $request->hasSession() || $request->user() || ! $response->isSuccessful()
            || $request->session()->has(self::SESSION_KEY)) {
            return;
        }

        $type = self::typeForRoute($request->route()?->getName());
        $path = '/'.ltrim($request->path(), '/');
        if ($type === null || mb_strlen($path) > self::MAX_PATH_LENGTH) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, ['type' => $type, 'path' => $path]);
    }

    /**
     * @return array{type: string, path: string}|null
     */
    public static function current(?Request $request): ?array
    {
        $value = $request && $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        if (! is_array($value) || ! in_array($value['type'] ?? null, self::TYPES, true)) {
            return null;
        }

        $path = $value['path'] ?? null;
        if (! is_string($path) || ! str_starts_with($path, '/') || mb_strlen($path) > self::MAX_PATH_LENGTH) {
            return null;
        }

        return ['type' => $value['type'], 'path' => $path];
    }
}
