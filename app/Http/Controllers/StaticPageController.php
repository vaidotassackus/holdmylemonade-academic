<?php

namespace App\Http\Controllers;

use App\Models\ArticleTranslation;
use App\Support\SeoTranslations;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class StaticPageController extends Controller
{
    /**
     * Show a static page with SEO props.
     */
    public function show(string $pageKey, string $locale): Response
    {
        $pages = config('static-pages.pages');
        $page = $pages[$pageKey] ?? null;

        if (! $page || ! isset($page[$locale])) {
            abort(404);
        }

        $pageConfig = $page[$locale];

        return Inertia::render($pageConfig['component'], [
            'relatedArticles' => $this->getRelatedArticles($pageKey, $locale),
            'seo' => [
                'locale' => $locale,
                'pageKey' => $pageKey,
                'alternates' => $this->buildAlternates($pageKey),
                'canonical' => $this->buildCanonical($pageKey, $locale),
                ...$this->metaText($pageKey, $locale, $pageConfig),
            ],
        ]);
    }

    /**
     * Title and description for the server-rendered HTML: from the page's
     * config entry when it has one, otherwise from the same translation keys
     * the page component uses (static.{pageKey in camelCase}.metaTitle).
     *
     * @return array{metaTitle: ?string, metaDescription: ?string}
     */
    private function metaText(string $pageKey, string $locale, array $pageConfig): array
    {
        if (isset($pageConfig['metaTitle'])) {
            return [
                'metaTitle' => $pageConfig['metaTitle'],
                'metaDescription' => $pageConfig['metaDescription'] ?? null,
            ];
        }

        return SeoTranslations::meta('static.'.Str::camel($pageKey), $locale);
    }

    /**
     * Get related articles for a landing page.
     */
    private function getRelatedArticles(string $pageKey, string $locale): array
    {
        $enSlugs = $this->relatedArticleSlugs()[$pageKey] ?? [];

        if (empty($enSlugs)) {
            return [];
        }

        // Find article IDs via EN slugs, then get translations in the requested locale
        $articleIds = ArticleTranslation::where('locale', 'en')
            ->whereIn('slug', $enSlugs)
            ->pluck('article_id');

        return ArticleTranslation::where('locale', $locale)
            ->whereIn('article_id', $articleIds)
            ->whereHas('article', fn ($q) => $q->where('is_published', true))
            ->with('article')
            ->get()
            ->map(function (ArticleTranslation $t) use ($locale) {
                $prefix = match ($locale) {
                    'lt' => '/lt/straipsniai',
                    'de' => '/de/artikel',
                    default => '/learn',
                };

                return [
                    'title' => $t->title,
                    'excerpt' => $t->excerpt,
                    'url' => $prefix.'/'.$t->slug,
                    'featured_image' => $t->article->featured_image,
                ];
            })
            ->values()
            ->toArray();
    }

    /**
     * Map landing pages to related article EN slugs.
     */
    private function relatedArticleSlugs(): array
    {
        return [
            'chore-rewards' => [
                'should-you-reward-kids-for-chores',
                'how-to-motivate-kids-to-do-chores',
                'age-appropriate-chores-for-kids',
            ],
            'habit-tracking' => [
                'how-to-help-kids-build-good-habits',
                'morning-routine-for-kids-step-by-step',
                'screen-time-for-kids-how-much-and-how',
                'kids-screen-time-what-experts-and-research-say',
            ],
            'morning-routine' => [
                'morning-routine-for-kids-step-by-step',
                'evening-routine-for-kids-how-to-end-the-day-without-stress',
                'how-to-help-kids-build-good-habits',
                'how-to-motivate-kids-during-summer-break',
            ],
            'evening-routine' => [
                'evening-routine-for-kids-how-to-end-the-day-without-stress',
                'morning-routine-for-kids-step-by-step',
                'screen-time-for-kids-how-much-and-how',
                'kids-screen-time-what-experts-and-research-say',
            ],
            'school-habits' => [
                'how-to-prepare-your-child-for-school-complete-guide',
                'kids-motivation-to-study-what-to-do-when-they-dont-want-to',
                'preparing-your-child-for-the-new-school-year',
                'how-to-motivate-kids-during-summer-break',
            ],
            'kids-savings' => [
                'allowance-for-kids-when-to-start',
                'family-budget-how-to-involve-kids-in-financial-planning',
                'should-you-reward-kids-for-chores',
            ],
            'chore-chart' => [
                'how-to-motivate-kids-to-do-chores',
                'age-appropriate-chores-for-kids',
                'how-to-motivate-kids-to-do-chores-without-nagging',
            ],
            'smart-goal-generator' => [
                'how-to-set-goals-for-kids-smart-method',
                'smart-goals-for-kids-examples',
                'goal-setting-activities-for-kids',
                'goal-setting-worksheet-for-kids',
            ],
        ];
    }

    /**
     * Build hreflang alternates for a page.
     */
    private function buildAlternates(string $pageKey): array
    {
        $pages = config('static-pages.pages');
        $page = $pages[$pageKey];
        $baseUrl = rtrim(config('app.url'), '/');

        $alternates = [];
        foreach ($page as $lang => $config) {
            $prefix = $lang === 'en' ? '' : "/{$lang}";
            $alternates[$lang] = $baseUrl.$prefix.'/'.$config['slug'];
        }

        // Add x-default pointing to EN version
        $alternates['x-default'] = $alternates['en'];

        return $alternates;
    }

    /**
     * Build canonical URL for a page.
     */
    private function buildCanonical(string $pageKey, string $locale): string
    {
        $pages = config('static-pages.pages');
        $config = $pages[$pageKey][$locale];
        $baseUrl = rtrim(config('app.url'), '/');
        $prefix = $locale === 'en' ? '' : "/{$locale}";

        return $baseUrl.$prefix.'/'.$config['slug'];
    }
}
