<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Share SEO meta data with the Blade view so that crawlers (Google, Facebook,
 * Twitter, LinkedIn) see proper meta tags in the initial HTML, without SSR.
 *
 * Works by intercepting Inertia page props before the response is sent.
 */
class ShareSeoWithBlade
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Only process full-page HTML responses (not XHR, JSON, or test responses)
        if (
            ! $request->header('X-Inertia')
            && ! app()->runningUnitTests()
            && $response->isSuccessful()
            && method_exists($response, 'getContent')
            && str_contains($response->headers->get('Content-Type', ''), 'text/html')
        ) {
            $content = $response->getContent();
            $processed = $this->process($content);

            if ($processed !== $content) {
                $response->setContent($processed);
            }
        }

        return $response;
    }

    /**
     * Add the page's SEO tags to a rendered app.blade.php document.
     */
    public function process(string $html): string
    {
        if (! str_contains($html, '</head>')) {
            return $html;
        }

        $seo = $this->extractSeoFromInertiaPage($html);

        return empty($seo) ? $html : $this->injectMetaTags($html, $seo);
    }

    /**
     * Pull SEO data from the Inertia data-page JSON embedded in the HTML.
     */
    private function extractSeoFromInertiaPage(string $html): array
    {
        if (! preg_match('/data-page="([^"]+)"/', $html, $matches)) {
            return [];
        }

        $json = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
        $page = json_decode($json, true);

        if (! $page || ! is_array($page)) {
            return [];
        }

        $props = $page['props'] ?? [];
        $seo = $props['seo'] ?? [];

        return [
            'title' => $seo['metaTitle'] ?? ($props['article']['title'] ?? ''),
            'description' => $seo['metaDescription'] ?? ($props['article']['excerpt'] ?? ''),
            'canonical' => $seo['canonical'] ?? '',
            'alternates' => $seo['alternates'] ?? [],
            'ogType' => $seo['ogType'] ?? 'website',
            'publishedAt' => $props['article']['published_at'] ?? '',
            'image' => $this->shareImageFor($html),
        ];
    }

    /**
     * The link preview image in the page's language (scripts/render-share-images.mjs).
     */
    private function shareImageFor(string $html): string
    {
        $lang = preg_match('/<html[^>]*\slang="([a-z]{2})/i', $html, $matches) ? strtolower($matches[1]) : 'en';

        return 'https://holdmylemonade.com/og-image-'.(in_array($lang, ['lt', 'en', 'de'], true) ? $lang : 'en').'.png';
    }

    /**
     * Inject proper meta tags into the <head> section of the HTML.
     */
    private function injectMetaTags(string $html, array $seo): string
    {
        $tags = '';

        // Title: replace the generic <title inertia>. The attribute has to stay,
        // or Inertia adds a second <title> instead of updating this one.
        // Callbacks keep "$1" or "\1" in a title literal.
        if (! empty($seo['title'])) {
            $title = e($seo['title']);
            // Avoid doubling "Hold My Lemonade" if already in the meta title
            $fullTitle = str_contains($title, 'Hold My Lemonade')
                ? $title
                : $title.' | Hold My Lemonade';
            $html = preg_replace_callback(
                '/<title(?:\s+inertia)?>[^<]*<\/title>/',
                fn () => '<title inertia>'.$fullTitle.'</title>',
                $html,
                1
            );

            $tags .= '<meta property="og:title" content="'.e($seo['title']).'" />'."\n";
            $tags .= '<meta name="twitter:title" content="'.e($seo['title']).'" />'."\n";
        }

        // Description: replace the generic meta description
        // app.blade.php has no description tag, so add one. The inertia
        // attribute lets the page's own <Head> replace it instead of adding a
        // second one once JavaScript runs.
        if (! empty($seo['description'])) {
            $description = '<meta name="description" content="'.e($seo['description']).'" inertia="description">';
            $html = preg_replace_callback(
                '/<meta name="description" content="[^"]*"[^>]*>/',
                fn () => $description,
                $html,
                1,
                $replaced
            );

            if ($replaced === 0) {
                $tags .= $description."\n";
            }

            $tags .= '<meta property="og:description" content="'.e($seo['description']).'" />'."\n";
            $tags .= '<meta name="twitter:description" content="'.e($seo['description']).'" />'."\n";
        }

        // Canonical
        if (! empty($seo['canonical'])) {
            $tags .= '<link rel="canonical" href="'.e($seo['canonical']).'" />'."\n";
            $tags .= '<meta property="og:url" content="'.e($seo['canonical']).'" />'."\n";
        }

        // hreflang alternates
        foreach ($seo['alternates'] as $lang => $url) {
            $tags .= '<link rel="alternate" hreflang="'.e($lang).'" href="'.e($url).'" />'."\n";
        }

        // Published time for articles
        if ($seo['ogType'] === 'article' && ! empty($seo['publishedAt'])) {
            $tags .= '<meta property="article:published_time" content="'.e($seo['publishedAt']).'" />'."\n";
        }

        // OG type, image, site name
        $tags .= '<meta property="og:type" content="'.e($seo['ogType']).'" />'."\n";
        $tags .= '<meta property="og:image" content="'.e($seo['image']).'" />'."\n";
        $tags .= '<meta property="og:image:width" content="1200" />'."\n";
        $tags .= '<meta property="og:image:height" content="630" />'."\n";
        $tags .= '<meta property="og:site_name" content="Hold My Lemonade" />'."\n";

        // Twitter card
        $tags .= '<meta name="twitter:card" content="summary_large_image" />'."\n";
        $tags .= '<meta name="twitter:image" content="'.e($seo['image']).'" />'."\n";

        // Inject before </head>
        $html = str_replace('</head>', $tags.'</head>', $html);

        return $html;
    }
}
