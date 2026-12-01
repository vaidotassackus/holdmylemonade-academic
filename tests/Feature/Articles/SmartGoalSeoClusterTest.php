<?php

namespace Tests\Feature\Articles;

use App\Models\ArticleTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SmartGoalSeoClusterTest extends TestCase
{
    use RefreshDatabase;

    public function test_localized_smart_goal_generator_pages_are_public_and_canonical(): void
    {
        $pages = [
            ['/tools/smart-goal-generator-for-kids', 'en'],
            ['/lt/irankiai/smart-tikslu-generatorius-vaikams', 'lt'],
            ['/de/tools/smart-ziele-generator-fuer-kinder', 'de'],
        ];

        foreach ($pages as [$url, $locale]) {
            $this->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Static/SmartGoalGenerator')
                    ->where('seo.locale', $locale)
                    ->where('seo.canonical', config('app.url').$url)
                    ->has('seo.alternates.en')
                    ->has('seo.alternates.lt')
                    ->has('seo.alternates.de')
                    ->has('seo.alternates.x-default'));
        }
    }

    public function test_article_sync_creates_the_smart_goal_cluster_with_search_metadata(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();

        $expected = [
            ['en', 'smart-goals-for-kids-examples', '/learn/smart-goals-for-kids-examples'],
            ['en', 'goal-setting-activities-for-kids', '/learn/goal-setting-activities-for-kids'],
            ['en', 'goal-setting-worksheet-for-kids', '/learn/goal-setting-worksheet-for-kids'],
            ['lt', 'smart-tikslu-vaikams-pavyzdziai', '/lt/straipsniai/smart-tikslu-vaikams-pavyzdziai'],
            ['lt', 'tikslu-kelimo-veiklos-vaikams', '/lt/straipsniai/tikslu-kelimo-veiklos-vaikams'],
            ['lt', 'smart-tikslu-darbo-lapas-vaikams', '/lt/straipsniai/smart-tikslu-darbo-lapas-vaikams'],
            ['de', 'smart-ziele-fuer-kinder-beispiele', '/de/artikel/smart-ziele-fuer-kinder-beispiele'],
            ['de', 'ziele-setzen-mit-kindern-uebungen', '/de/artikel/ziele-setzen-mit-kindern-uebungen'],
            ['de', 'smart-ziele-arbeitsblatt-fuer-kinder', '/de/artikel/smart-ziele-arbeitsblatt-fuer-kinder'],
        ];

        foreach ($expected as [$locale, $slug, $url]) {
            $translation = ArticleTranslation::query()
                ->where('locale', $locale)
                ->where('slug', $slug)
                ->with('article')
                ->firstOrFail();

            $this->assertSame('motivation', $translation->article->category);
            $this->assertNotEmpty($translation->meta_title);
            $this->assertNotEmpty($translation->meta_description);
            $this->assertCount(3, $translation->faqs);

            $this->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Articles/Show')
                    ->where('article.slug', $slug)
                    ->where('article.category', 'motivation')
                    ->where('seo.locale', $locale)
                    ->has('article.faqs', 3)
                    ->has('relatedArticles', 3));
        }
    }
}
