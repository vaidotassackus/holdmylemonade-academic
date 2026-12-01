<?php

namespace App\Console\Commands;

use App\Http\Controllers\AiVisibilityLandingController;
use App\Models\Article;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class GenerateSitemap extends Command
{
    protected $signature = 'sitemap:generate';

    protected $description = 'Generate sitemap.xml with localized URLs and hreflang alternates';

    public function handle(): int
    {
        $baseUrl = rtrim(config('app.url'), '/');
        $pages = config('static-pages.pages');
        $locales = config('static-pages.supported_locales', ['en', 'lt', 'de']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'.PHP_EOL;
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'.PHP_EOL;
        $xml .= '        xmlns:xhtml="http://www.w3.org/1999/xhtml">'.PHP_EOL;

        // Homepage (with alternates for all locales)
        $homePaths = [
            'en' => '/',
            'lt' => '/lt',
            'de' => '/de',
        ];
        $xml .= $this->generateLocalizedUrl($baseUrl, $homePaths, $locales, 'weekly', '1.0');

        // Static pages with alternates for all locales
        foreach ($pages as $pageKey => $localeConfigs) {
            $paths = [];
            foreach ($locales as $locale) {
                if (isset($localeConfigs[$locale]['slug'])) {
                    $prefix = $locale === 'en' ? '' : "/{$locale}";
                    $paths[$locale] = $prefix.'/'.$localeConfigs[$locale]['slug'];
                }
            }

            $priority = $this->getPriority($pageKey);
            $changefreq = $this->getChangefreq($pageKey);

            $xml .= $this->generateLocalizedUrl($baseUrl, $paths, $locales, $changefreq, $priority);
        }

        // AI visibility / comparison landing pages
        foreach (AiVisibilityLandingController::PAGES as $page) {
            $xml .= $this->generateSimpleUrl($baseUrl, '/'.$page['slug'], 'weekly', '0.85');
        }

        // Article index pages
        $articleIndexPaths = [
            'en' => '/learn',
            'lt' => '/lt/straipsniai',
            'de' => '/de/artikel',
        ];
        $xml .= $this->generateLocalizedUrl($baseUrl, $articleIndexPaths, $locales, 'weekly', '0.7');

        // Article category pages
        $categories = Article::published()
            ->whereNotNull('category')
            ->distinct()
            ->pluck('category')
            ->filter()
            ->values();

        foreach ($categories as $category) {
            $categoryPaths = [];
            foreach ($locales as $locale) {
                $hasArticles = Article::published()
                    ->where('category', $category)
                    ->forLocale($locale)
                    ->exists();

                if ($hasArticles) {
                    $categoryPaths[$locale] = $this->categoryPath($locale, $category);
                }
            }

            if (! empty($categoryPaths)) {
                $xml .= $this->generateLocalizedUrl($baseUrl, $categoryPaths, $locales, 'weekly', '0.65');
            }
        }

        // Individual article pages
        $articles = Article::published()->with('translations')->orderByDesc('published_at')->get();
        foreach ($articles as $article) {
            $articlePaths = [];
            foreach ($article->availableLocales() as $articleLocale) {
                $slug = $article->slug($articleLocale);
                if ($slug) {
                    $articlePaths[$articleLocale] = match ($articleLocale) {
                        'lt' => '/lt/straipsniai/'.$slug,
                        'de' => '/de/artikel/'.$slug,
                        default => '/learn/'.$slug,
                    };
                }
            }

            if (! empty($articlePaths)) {
                $lastmod = ($article->updated_at ?? $article->published_at)?->format('Y-m-d');
                $xml .= $this->generateLocalizedUrl($baseUrl, $articlePaths, $locales, 'monthly', '0.6', $lastmod);
            }
        }

        $xml .= '</urlset>'.PHP_EOL;

        File::put(public_path('sitemap.xml'), $xml);

        $this->info('Sitemap generated successfully at public/sitemap.xml');

        return 0;
    }

    /**
     * Generate URL entries with hreflang alternates for all locales.
     */
    private function generateLocalizedUrl(string $baseUrl, array $paths, array $locales, string $changefreq, string $priority, ?string $lastmod = null): string
    {
        $xml = '';

        // Generate a <url> entry for each locale
        foreach ($locales as $locale) {
            if (! isset($paths[$locale])) {
                continue;
            }

            $url = $baseUrl.$paths[$locale];
            $xml .= "    <url>\n";
            $xml .= "        <loc>{$url}</loc>\n";

            if ($lastmod) {
                $xml .= "        <lastmod>{$lastmod}</lastmod>\n";
            }

            // Add hreflang alternates for all locales
            foreach ($locales as $altLocale) {
                if (isset($paths[$altLocale])) {
                    $altUrl = $baseUrl.$paths[$altLocale];
                    $xml .= "        <xhtml:link rel=\"alternate\" hreflang=\"{$altLocale}\" href=\"{$altUrl}\" />\n";
                }
            }

            // x-default points to English
            if (isset($paths['en'])) {
                $defaultUrl = $baseUrl.$paths['en'];
                $xml .= "        <xhtml:link rel=\"alternate\" hreflang=\"x-default\" href=\"{$defaultUrl}\" />\n";
            }

            $xml .= "        <changefreq>{$changefreq}</changefreq>\n";
            $xml .= "        <priority>{$priority}</priority>\n";
            $xml .= "    </url>\n";
        }

        return $xml;
    }

    /**
     * Generate a simple URL entry without alternates.
     */
    private function generateSimpleUrl(string $baseUrl, string $path, string $changefreq, string $priority): string
    {
        $url = $baseUrl.$path;

        return "    <url>\n        <loc>{$url}</loc>\n        <changefreq>{$changefreq}</changefreq>\n        <priority>{$priority}</priority>\n    </url>\n";
    }

    private function getPriority(string $pageKey): string
    {
        return match ($pageKey) {
            'how-it-works', 'for-parents' => '0.9',
            'rewards-system', 'chore-rewards', 'habit-tracking',
            'morning-routine', 'evening-routine', 'school-habits',
            'kids-savings', 'chore-chart' => '0.8',
            'smart-goal-generator' => '0.9',
            'about', 'contact' => '0.6',
            'privacy', 'terms' => '0.4',
            'cookies' => '0.3',
            default => '0.5',
        };
    }

    private function getChangefreq(string $pageKey): string
    {
        return match ($pageKey) {
            'privacy', 'terms', 'cookies' => 'yearly',
            default => 'monthly',
        };
    }

    private function categoryPath(string $locale, string $category): string
    {
        $slug = $this->categorySlugMap($locale)[$category] ?? $category;

        return match ($locale) {
            'lt' => "/lt/straipsniai/kategorija/{$slug}",
            'de' => "/de/artikel/kategorie/{$slug}",
            default => "/learn/category/{$slug}",
        };
    }

    private function categorySlugMap(string $locale): array
    {
        return [
            'lt' => [
                'chores' => 'pareigos',
                'routines' => 'rutinos',
                'rewards' => 'apdovanojimai',
                'habits' => 'iprociai',
                'screen-time' => 'ekranu-laikas',
                'finances' => 'finansai',
                'independence' => 'savarankiskumas',
                'school' => 'mokykla',
                'motivation' => 'motyvacija',
            ],
            'de' => [
                'chores' => 'aufgaben',
                'routines' => 'routinen',
                'rewards' => 'belohnungen',
                'habits' => 'gewohnheiten',
                'screen-time' => 'bildschirmzeit',
                'finances' => 'finanzen',
                'independence' => 'selbststaendigkeit',
                'school' => 'schule',
                'motivation' => 'motivation',
            ],
            'en' => [
                'chores' => 'chores',
                'routines' => 'routines',
                'rewards' => 'rewards',
                'habits' => 'habits',
                'screen-time' => 'screen-time',
                'finances' => 'finances',
                'independence' => 'independence',
                'school' => 'school',
                'motivation' => 'motivation',
            ],
        ][$locale] ?? $this->categorySlugMap('en');
    }
}
