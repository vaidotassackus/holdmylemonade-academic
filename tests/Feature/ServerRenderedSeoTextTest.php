<?php

namespace Tests\Feature;

use App\Http\Controllers\AiVisibilityLandingController;
use App\Http\Middleware\ShareSeoWithBlade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Crawlers that do not run JavaScript only see app.blade.php plus what
 * ShareSeoWithBlade adds, so every public landing page needs its own title
 * and description there, not just in the browser.
 */
class ServerRenderedSeoTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_landing_page_sends_its_own_title_and_one_description(): void
    {
        $paths = $this->landingPaths();
        $middleware = new ShareSeoWithBlade;

        foreach ($paths as $path) {
            $html = $middleware->process($this->get($path)->assertOk()->getContent());

            preg_match_all('/<title[^>]*>([^<]*)<\/title>/', $html, $titles);
            $this->assertCount(1, $titles[1], "{$path} must have exactly one <title>");
            $this->assertNotSame('Hold My Lemonade', $titles[1][0], "{$path} still sends the generic title");
            $this->assertStringContainsString('Hold My Lemonade', $titles[1][0], "{$path} title lost the brand");
            $this->assertSame(
                1,
                preg_match_all('/<meta name="description" content="[^"]+" inertia="description">/', $html),
                "{$path} needs exactly one description the page can take over"
            );
        }

        $this->assertCount(59, $paths, 'the sitemap had 59 such pages when this test was written');
    }

    public function test_server_text_matches_what_the_browser_shows(): void
    {
        $middleware = new ShareSeoWithBlade;
        $render = fn (string $path) => $middleware->process($this->get($path)->assertOk()->getContent());

        $contact = $render('/lt/kontaktai');
        $this->assertStringContainsString('<title inertia>Kontaktai | Hold My Lemonade</title>', $contact);
        $this->assertStringContainsString(
            '<meta name="description" content="'.e(json_decode(file_get_contents(resource_path('js/i18n/lt.json')), true)['static']['contact']['metaDescription']).'" inertia="description">',
            $contact
        );

        $this->assertStringContainsString('<title inertia>Hold My Lemonade: Motivation system for kids</title>', $render('/'));
        $this->assertStringContainsString('<title inertia>SMART tikslų generatorius vaikams | Hold My Lemonade</title>', $render('/lt/irankiai/smart-tikslu-generatorius-vaikams'));
        $this->assertStringContainsString(
            '<title inertia>'.e(AiVisibilityLandingController::PAGES['busykid-alternatives']['title']).' | Hold My Lemonade</title>',
            $render('/alternatives/busykid')
        );
    }

    /**
     * @return list<string>
     */
    private function landingPaths(): array
    {
        $paths = ['/', '/lt', '/de', '/learn', '/lt/straipsniai', '/de/artikel'];

        foreach (config('static-pages.pages') as $locales) {
            foreach ($locales as $locale => $page) {
                $paths[] = ($locale === 'en' ? '' : "/{$locale}").'/'.$page['slug'];
            }
        }

        foreach (AiVisibilityLandingController::PAGES as $page) {
            $paths[] = '/'.$page['slug'];
        }

        return $paths;
    }
}
