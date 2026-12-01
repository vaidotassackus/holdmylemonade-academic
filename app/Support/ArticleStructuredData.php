<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

class ArticleStructuredData
{
    private const SITE = 'https://holdmylemonade.com';

    /**
     * Schema.org blocks for an article page, built on the server.
     *
     * These used to be created in the browser by JsonLd.vue, which meant Google
     * only saw them if it chose to render our JavaScript. Search engines read the
     * markup first, so the structured data has to be in the HTML that ships.
     *
     * @param  array<string, mixed>  $article
     * @param  array<string, mixed>  $seo
     * @param  array<int, array<string, mixed>>  $related
     * @return array<int, array<string, mixed>>
     */
    public static function build(array $article, array $seo, array $related = []): array
    {
        $locale = $seo['locale'] ?? 'en';
        $canonical = $seo['canonical'] ?? self::SITE;
        $categoryLabel = self::categoryLabel($article['category'] ?? null, $locale);
        $categoryUrl = $article['category_url'] ?? null;

        $schemas = [
            self::article($article, $seo, $locale, $canonical, $categoryLabel, $categoryUrl),
            self::breadcrumb($article, $locale, $categoryLabel, $categoryUrl),
        ];

        if ($faq = self::faq($article['faqs'] ?? [])) {
            $schemas[] = $faq;
        }

        if ($list = self::relatedList($related, $locale)) {
            $schemas[] = $list;
        }

        return $schemas;
    }

    /**
     * @param  array<string, mixed>  $article
     * @param  array<string, mixed>  $seo
     * @return array<string, mixed>
     */
    private static function article(
        array $article,
        array $seo,
        string $locale,
        string $canonical,
        ?string $categoryLabel,
        ?string $categoryUrl,
    ): array {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article['title'] ?? '',
            'description' => $seo['metaDescription'] ?? ($article['excerpt'] ?? ''),
            'datePublished' => $article['published_at'] ?? null,
            'author' => [
                '@type' => 'Organization',
                'name' => 'Hold My Lemonade',
                'url' => self::SITE,
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'Hold My Lemonade',
                'url' => self::SITE,
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => self::SITE.'/favicon-32x32.png',
                ],
            ],
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonical,
            ],
            'inLanguage' => self::languageTag($locale),
        ];

        if (! empty($article['featured_image'])) {
            $schema['image'] = self::absolute($article['featured_image']);
        }

        if (! empty($article['updated_at'])) {
            $schema['dateModified'] = $article['updated_at'];
        }

        if ($categoryLabel) {
            $schema['articleSection'] = $categoryLabel;
            $schema['about'] = ['@type' => 'Thing', 'name' => $categoryLabel];
        }

        if ($categoryLabel && $categoryUrl) {
            $schema['isPartOf'] = [
                '@type' => 'CollectionPage',
                'name' => $categoryLabel,
                'url' => $categoryUrl,
            ];
        }

        return array_filter($schema, fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $article
     * @return array<string, mixed>
     */
    private static function breadcrumb(array $article, string $locale, ?string $categoryLabel, ?string $categoryUrl): array
    {
        $items = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Hold My Lemonade',
                'item' => $locale === 'en' ? self::SITE.'/' : self::SITE.'/'.$locale,
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => self::indexLabel($locale),
                'item' => self::indexUrl($locale),
            ],
        ];

        if ($categoryLabel && $categoryUrl) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $categoryLabel,
                'item' => $categoryUrl,
            ];
        }

        $items[] = [
            '@type' => 'ListItem',
            'position' => count($items) + 1,
            'name' => $article['title'] ?? '',
        ];

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * @param  array<int, array<string, string>>  $faqs
     * @return array<string, mixed>|null
     */
    private static function faq(array $faqs): ?array
    {
        if (empty($faqs)) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $faq) => [
                '@type' => 'Question',
                'name' => $faq['question'] ?? '',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $faq['answer'] ?? '',
                ],
            ], array_values($faqs)),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $related
     * @return array<string, mixed>|null
     */
    private static function relatedList(array $related, string $locale): ?array
    {
        if (empty($related)) {
            return null;
        }

        $items = [];

        foreach (array_values($related) as $index => $item) {
            $entry = [
                '@type' => 'Article',
                'headline' => $item['title'] ?? '',
                'url' => self::absolute($item['url'] ?? ''),
            ];

            if (! empty($item['excerpt'])) {
                $entry['description'] = $item['excerpt'];
            }

            if (! empty($item['featured_image'])) {
                $entry['image'] = self::absolute($item['featured_image']);
            }

            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'item' => $entry,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'name' => self::relatedLabel($locale),
            'itemListElement' => $items,
        ];
    }

    /**
     * Category names live in the interface translations, so the schema and the
     * visible breadcrumb never drift apart.
     */
    private static function categoryLabel(?string $category, string $locale): ?string
    {
        if (! $category) {
            return null;
        }

        return self::uiString($locale, 'articles.category.'.$category);
    }

    private static function indexLabel(string $locale): string
    {
        return match ($locale) {
            'lt' => 'Straipsniai',
            'de' => 'Artikel',
            default => 'Learn',
        };
    }

    private static function indexUrl(string $locale): string
    {
        return match ($locale) {
            'lt' => self::SITE.'/lt/straipsniai',
            'de' => self::SITE.'/de/artikel',
            default => self::SITE.'/learn',
        };
    }

    private static function relatedLabel(string $locale): string
    {
        return self::uiString($locale, 'articles.relatedTitle')
            ?? match ($locale) {
                'lt' => 'Susiję straipsniai',
                'de' => 'Verwandte Artikel',
                default => 'Related articles',
            };
    }

    private static function uiString(string $locale, string $key): ?string
    {
        $strings = Cache::rememberForever('ui-strings:'.$locale, function () use ($locale) {
            $path = resource_path("js/i18n/{$locale}.json");

            if (! is_file($path)) {
                return [];
            }

            return json_decode((string) file_get_contents($path), true) ?: [];
        });

        $value = $strings[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function languageTag(string $locale): string
    {
        return match ($locale) {
            'lt' => 'lt-LT',
            'de' => 'de-DE',
            default => 'en-US',
        };
    }

    private static function absolute(string $url): string
    {
        if ($url === '' || str_starts_with($url, 'http')) {
            return $url;
        }

        return self::SITE.'/'.ltrim($url, '/');
    }
}
