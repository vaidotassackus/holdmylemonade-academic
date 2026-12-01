<?php

namespace Tests\Feature\Articles;

use App\Models\ArticleTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PracticalSeoArticlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_sync_creates_practical_seo_articles_with_complete_metadata(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();

        $expected = [
            ['lt', 'motyvacine-lentele-vaikams', '/lt/straipsniai/motyvacine-lentele-vaikams', 'rewards', '/images/articles/19-reward-chart-v2.jpg'],
            ['en', 'reward-chart-for-kids-that-works', '/learn/reward-chart-for-kids-that-works', 'rewards', '/images/articles/19-reward-chart-v2.jpg'],
            ['lt', 'vaiku-dienos-rutina-pagal-amziu', '/lt/straipsniai/vaiku-dienos-rutina-pagal-amziu', 'routines', '/images/articles/20-daily-routine.jpg'],
            ['en', 'daily-routine-for-kids-by-age', '/learn/daily-routine-for-kids-by-age', 'routines', '/images/articles/20-daily-routine.jpg'],
            ['lt', 'tasku-sistema-vaikams', '/lt/straipsniai/tasku-sistema-vaikams', 'rewards', '/images/articles/21-points-system.jpg'],
            ['en', 'point-system-for-kids', '/learn/point-system-for-kids', 'rewards', '/images/articles/21-points-system.jpg'],
            ['lt', 'kaip-ismokyti-vaika-taupyti', '/lt/straipsniai/kaip-ismokyti-vaika-taupyti', 'finances', '/images/articles/22-kids-saving.jpg'],
            ['en', 'how-to-teach-kids-to-save-money', '/learn/how-to-teach-kids-to-save-money', 'finances', '/images/articles/22-kids-saving.jpg'],
            ['lt', 'pareigu-paskirstymas-keliems-vaikams', '/lt/straipsniai/pareigu-paskirstymas-keliems-vaikams', 'chores', '/images/articles/23-sibling-chores.jpg'],
            ['en', 'how-to-divide-chores-between-siblings', '/learn/how-to-divide-chores-between-siblings', 'chores', '/images/articles/23-sibling-chores.jpg'],
            ['lt', 'seimos-susirinkimas-savaites-planui', '/lt/straipsniai/seimos-susirinkimas-savaites-planui', 'routines', '/images/articles/24-family-meeting.jpg'],
            ['en', 'family-meeting-agenda-for-kids', '/learn/family-meeting-agenda-for-kids', 'routines', '/images/articles/24-family-meeting.jpg'],
        ];

        foreach ($expected as [$locale, $slug, $url, $category, $image]) {
            $translation = ArticleTranslation::query()
                ->where('locale', $locale)
                ->where('slug', $slug)
                ->with('article')
                ->firstOrFail();

            $this->assertSame($category, $translation->article->category);
            $this->assertSame($image, $translation->article->featured_image);
            $this->assertNotEmpty($translation->meta_title);
            $this->assertNotEmpty($translation->meta_description);
            $this->assertCount(3, $translation->faqs);
            $this->assertFileExists(public_path($image));

            [$width, $height] = getimagesize(public_path($image));
            $this->assertSame(1200, $width);
            $this->assertSame(630, $height);

            $this->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Articles/Show')
                    ->where('article.slug', $slug)
                    ->where('article.category', $category)
                    ->where('article.featured_image', $image)
                    ->where('seo.locale', $locale)
                    ->has('article.faqs', 3)
                    ->has('relatedArticles', 3));
        }
    }

    public function test_reward_chart_uses_lemo_as_its_scoring_unit(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();

        $lithuanian = ArticleTranslation::query()
            ->where('locale', 'lt')
            ->where('slug', 'motyvacine-lentele-vaikams')
            ->firstOrFail();

        $lithuanian->update([
            'excerpt' => 'Už atliktą veiksmą uždedama žvaigždutė.',
            'body' => 'Surinktos žvaigždutės keičiamos į apdovanojimą.',
        ]);

        $english = ArticleTranslation::query()
            ->where('locale', 'en')
            ->where('slug', 'reward-chart-for-kids-that-works')
            ->firstOrFail();

        $english->update([
            'excerpt' => 'Give a star for each completed action.',
            'body' => 'Saved stars can be exchanged for a reward.',
        ]);

        $this->artisan('articles:sync')->assertSuccessful();

        $lithuanian->refresh();

        $lithuanianCopy = implode(' ', [
            $lithuanian->excerpt,
            $lithuanian->meta_description,
            $lithuanian->body,
            json_encode($lithuanian->faqs, JSON_UNESCAPED_UNICODE),
        ]);

        $this->assertStringContainsString('Lemo', $lithuanianCopy);
        $this->assertStringNotContainsString('žvaigžd', mb_strtolower($lithuanianCopy));

        $english->refresh();

        $englishCopy = implode(' ', [
            $english->excerpt,
            $english->meta_description,
            $english->body,
            json_encode($english->faqs),
        ]);

        $this->assertStringContainsString('Lemo', $englishCopy);
        $this->assertDoesNotMatchRegularExpression('/\\bstars?\\b/i', $englishCopy);
    }

    public function test_new_practical_articles_keep_product_language_and_core_guidance(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();

        $expectedCopy = [
            ['lt', 'kaip-ismokyti-vaika-taupyti', 'Lemo nėra valiuta'],
            ['en', 'how-to-teach-kids-to-save-money', 'Lemo is not currency'],
            ['lt', 'pareigu-paskirstymas-keliems-vaikams', 'Sąžininga nereiškia identiška'],
            ['en', 'how-to-divide-chores-between-siblings', 'Fair does not mean the same'],
            ['lt', 'seimos-susirinkimas-savaites-planui', '15 minučių darbotvarkė'],
            ['en', 'family-meeting-agenda-for-kids', 'A 15-minute agenda'],
        ];

        foreach ($expectedCopy as [$locale, $slug, $needle]) {
            $translation = ArticleTranslation::query()
                ->where('locale', $locale)
                ->where('slug', $slug)
                ->firstOrFail();

            $this->assertStringContainsString($needle, $translation->body);
            $this->assertStringContainsString('Lemo', $translation->body);
        }
    }
}
