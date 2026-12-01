<?php

namespace Tests\Feature;

use App\Http\Middleware\ShareSeoWithBlade;
use App\Models\ArticleTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The middleware skips itself under unit tests, so these tests run its
 * process() step on the real app.blade.php output.
 */
class SeoTitleInjectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_page_html_carries_the_article_title(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();
        $metaTitle = ArticleTranslation::query()
            ->where('locale', 'en')
            ->where('slug', 'family-meeting-agenda-for-kids')
            ->value('meta_title');

        $html = (new ShareSeoWithBlade)->process(
            $this->get('/learn/family-meeting-agenda-for-kids')->assertOk()->getContent()
        );

        $this->assertStringContainsString('<title inertia>'.e($metaTitle).'</title>', $html);
        $this->assertSame(1, substr_count($html, '<title'), 'Inertia must update the one title, not add a second');
    }

    public function test_title_without_the_brand_gets_the_same_separator_as_the_app(): void
    {
        $page = ['component' => 'Articles/Show', 'props' => ['seo' => ['metaTitle' => 'Chore chart']], 'url' => '/x', 'version' => ''];
        $html = '<html><head><title inertia>Hold My Lemonade</title></head>'
            .'<body><div id="app" data-page="'.e(json_encode($page)).'"></div></body></html>';

        $this->assertStringContainsString(
            '<title inertia>Chore chart | Hold My Lemonade</title>',
            (new ShareSeoWithBlade)->process($html),
            'resources/js/app.js adds " | Hold My Lemonade" the same way'
        );
    }

    public function test_link_preview_image_follows_the_page_language(): void
    {
        foreach (['/lt' => 'lt', '/' => 'en', '/de' => 'de'] as $path => $lang) {
            $html = (new ShareSeoWithBlade)->process($this->get($path)->assertOk()->getContent());

            $this->assertStringContainsString(
                '<meta property="og:image" content="https://holdmylemonade.com/og-image-'.$lang.'.png" />',
                $html,
                $path
            );
            $this->assertStringContainsString(
                '<meta name="twitter:image" content="https://holdmylemonade.com/og-image-'.$lang.'.png" />',
                $html,
                $path
            );
            $this->assertFileExists(public_path('og-image-'.$lang.'.png'));
        }
    }

    public function test_title_with_replacement_syntax_is_kept_literally(): void
    {
        $page = ['component' => 'Articles/Show', 'props' => ['seo' => [
            'metaTitle' => 'Save $10 and \1 a week | Hold My Lemonade',
            'metaDescription' => 'Costs $0',
        ]], 'url' => '/x', 'version' => ''];
        $html = '<html><head><meta name="description" content="Generic">'
            .'<title inertia>Hold My Lemonade</title></head>'
            .'<body><div id="app" data-page="'.e(json_encode($page)).'"></div></body></html>';

        $html = (new ShareSeoWithBlade)->process($html);

        $this->assertStringContainsString('<title inertia>Save $10 and \1 a week | Hold My Lemonade</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Costs $0" inertia="description">', $html);
    }
}
