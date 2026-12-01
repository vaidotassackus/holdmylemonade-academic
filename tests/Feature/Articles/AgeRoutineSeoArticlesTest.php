<?php

namespace Tests\Feature\Articles;

use App\Models\ArticleTranslation;
use Database\Seeders\ArticleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AgeRoutineSeoArticlesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The fifteen guides added in November 2026, as [locale, slug, url] per
     * language.
     */
    private const NEW_ARTICLES = [
        'routines|/images/articles/05-morning-routine.jpg' => [
            ['lt', 'dienotvarke-6-8-metu-vaikui', '/lt/straipsniai/dienotvarke-6-8-metu-vaikui'],
            ['en', 'daily-schedule-for-6-to-8-year-olds', '/learn/daily-schedule-for-6-to-8-year-olds'],
            ['de', 'tagesablauf-fuer-6-bis-8-jaehrige', '/de/artikel/tagesablauf-fuer-6-bis-8-jaehrige'],
        ],
        'routines|/images/articles/15-new-school-year-v2.jpg' => [
            ['lt', 'dienotvarke-10-13-metu-vaikui', '/lt/straipsniai/dienotvarke-10-13-metu-vaikui'],
            ['en', 'daily-routine-for-10-to-13-year-olds', '/learn/daily-routine-for-10-to-13-year-olds'],
            ['de', 'tagesablauf-fuer-10-bis-13-jaehrige', '/de/artikel/tagesablauf-fuer-10-bis-13-jaehrige'],
        ],
        'routines|/images/articles/07-age-chores.jpg' => [
            ['lt', 'rutina-po-pamoku-vaikams', '/lt/straipsniai/rutina-po-pamoku-vaikams'],
            ['en', 'after-school-routine-for-kids', '/learn/after-school-routine-for-kids'],
            ['de', 'nachmittagsroutine-nach-der-schule', '/de/artikel/nachmittagsroutine-nach-der-schule'],
        ],
        'school|/images/articles/12-school-prep.jpg' => [
            ['lt', 'vaiko-tikslai-mokslo-metams-pagal-klase', '/lt/straipsniai/vaiko-tikslai-mokslo-metams-pagal-klase'],
            ['en', 'goals-for-my-child-this-school-year', '/learn/goals-for-my-child-this-school-year'],
            ['de', 'ziele-fuer-mein-kind-im-schuljahr', '/de/artikel/ziele-fuer-mein-kind-im-schuljahr'],
        ],
        'independence|/images/articles/04-cleaning-tips.jpg' => [
            ['lt', 'ka-vaikas-gali-daryti-pats-pagal-amziu', '/lt/straipsniai/ka-vaikas-gali-daryti-pats-pagal-amziu'],
            ['en', 'what-kids-can-do-on-their-own-by-age', '/learn/what-kids-can-do-on-their-own-by-age'],
            ['de', 'was-kinder-in-welchem-alter-allein-koennen', '/de/artikel/was-kinder-in-welchem-alter-allein-koennen'],
        ],
        'school|/images/articles/13-study-motivation.jpg' => [
            ['lt', 'kaip-ismokyti-vaika-mokytis-savarankiskai', '/lt/straipsniai/kaip-ismokyti-vaika-mokytis-savarankiskai'],
            ['en', 'how-to-teach-a-child-to-study-independently', '/learn/how-to-teach-a-child-to-study-independently'],
            ['de', 'selbststaendig-lernen-hausaufgaben-routine', '/de/artikel/selbststaendig-lernen-hausaufgaben-routine'],
        ],
        'routines|/images/articles/02-evening-routine.jpg' => [
            ['lt', 'kada-vaikas-turi-eiti-miegoti-pagal-amziu', '/lt/straipsniai/kada-vaikas-turi-eiti-miegoti-pagal-amziu'],
            ['en', 'bedtime-by-age-chart-for-kids', '/learn/bedtime-by-age-chart-for-kids'],
            ['de', 'schlafenszeit-kinder-tabelle-nach-alter', '/de/artikel/schlafenszeit-kinder-tabelle-nach-alter'],
        ],
        'chores|/images/articles/22-kids-saving.jpg' => [
            ['lt', 'pareigu-programele-paaugliams', '/lt/straipsniai/pareigu-programele-paaugliams'],
            ['en', 'chore-app-for-tweens-and-teens', '/learn/chore-app-for-tweens-and-teens'],
            ['de', 'aufgaben-app-fuer-teenager', '/de/artikel/aufgaben-app-fuer-teenager'],
        ],
        'routines|/images/articles/01-family-goals.jpg' => [
            ['lt', 'dienotvarke-4-5-metu-vaikui', '/lt/straipsniai/dienotvarke-4-5-metu-vaikui'],
            ['en', 'daily-schedule-for-4-and-5-year-olds', '/learn/daily-schedule-for-4-and-5-year-olds'],
            ['de', 'tagesablauf-fuer-4-bis-5-jaehrige', '/de/artikel/tagesablauf-fuer-4-bis-5-jaehrige'],
        ],
        'motivation|/images/articles/16-christmas.jpg' => [
            ['lt', 'nauju-metu-tikslai-vaikams-pavyzdziai-pagal-amziu', '/lt/straipsniai/nauju-metu-tikslai-vaikams-pavyzdziai-pagal-amziu'],
            ['en', 'new-years-goals-for-kids-examples-by-age', '/learn/new-years-goals-for-kids-examples-by-age'],
            ['de', 'neujahrsvorsaetze-fuer-kinder-beispiele-nach-alter', '/de/artikel/neujahrsvorsaetze-fuer-kinder-beispiele-nach-alter'],
        ],
        'routines|/images/articles/06-reward-debate.jpg' => [
            ['lt', 'ziemos-atostogu-dienotvarke-vaikams', '/lt/straipsniai/ziemos-atostogu-dienotvarke-vaikams'],
            ['en', 'winter-break-schedule-for-kids', '/learn/winter-break-schedule-for-kids'],
            ['de', 'weihnachtsferien-tagesablauf-fuer-kinder', '/de/artikel/weihnachtsferien-tagesablauf-fuer-kinder'],
        ],
        'rewards|/images/articles/03-motivate-chores-v2.jpg' => [
            ['lt', 'apdovanojimu-idejos-vaikams-pagal-amziu', '/lt/straipsniai/apdovanojimu-idejos-vaikams-pagal-amziu'],
            ['en', 'reward-ideas-for-kids-by-age', '/learn/reward-ideas-for-kids-by-age'],
            ['de', 'belohnungsideen-fuer-kinder-nach-alter', '/de/artikel/belohnungsideen-fuer-kinder-nach-alter'],
        ],
        'routines|/images/articles/20-daily-routine.jpg' => [
            ['lt', 'ryto-rutina-10-13-metu-vaikui', '/lt/straipsniai/ryto-rutina-10-13-metu-vaikui'],
            ['en', 'morning-routine-for-10-to-13-year-olds', '/learn/morning-routine-for-10-to-13-year-olds'],
            ['de', 'morgenroutine-fuer-10-bis-13-jaehrige', '/de/artikel/morgenroutine-fuer-10-bis-13-jaehrige'],
        ],
        'routines|/images/articles/19-reward-chart-v2.jpg' => [
            ['lt', 'rutinos-programele-vaikams-kaip-issirinkti', '/lt/straipsniai/rutinos-programele-vaikams-kaip-issirinkti'],
            ['en', 'routine-app-for-kids-how-to-choose', '/learn/routine-app-for-kids-how-to-choose'],
            ['de', 'routine-app-fuer-kinder-auswaehlen', '/de/artikel/routine-app-fuer-kinder-auswaehlen'],
        ],
        'rewards|/images/articles/16-christmas.jpg' => [
            ['lt', 'kaledines-dovanos-vaikams-pagal-amziu', '/lt/straipsniai/kaledines-dovanos-vaikams-pagal-amziu'],
            ['en', 'christmas-gifts-for-kids-by-age', '/learn/christmas-gifts-for-kids-by-age'],
            ['de', 'weihnachtsgeschenke-fuer-kinder-nach-alter', '/de/artikel/weihnachtsgeschenke-fuer-kinder-nach-alter'],
        ],
    ];

    /**
     * German versions of the six practical guides that had only lt and en.
     */
    private const GERMAN_PRACTICAL_GUIDES = [
        'belohnungstafel-fuer-kinder' => 'reward-chart-for-kids-that-works',
        'tagesablauf-fuer-kinder-nach-alter' => 'daily-routine-for-kids-by-age',
        'punktesystem-fuer-kinder' => 'point-system-for-kids',
        'kindern-sparen-beibringen' => 'how-to-teach-kids-to-save-money',
        'aufgaben-unter-geschwistern-aufteilen' => 'how-to-divide-chores-between-siblings',
        'familienkonferenz-mit-kindern' => 'family-meeting-agenda-for-kids',
    ];

    /**
     * The evening routine and family goals guides were written in the admin
     * panel, so neither the seeder nor the sync command creates them. Both are
     * live in all three languages.
     */
    private const LIVE_ONLY_LINKS = [
        '/lt/straipsniai/vakaro-rutina-vaikams-kaip-uzbaigti-diena-be-streso',
        '/learn/evening-routine-for-kids-how-to-end-the-day-without-stress',
        '/de/artikel/abendroutine-fuer-kinder-stressfrei-den-tag-beenden',
        '/lt/straipsniai/kaip-kelti-seimos-tikslus-kuriu-vaikai-is-tiesu-laikosi',
        '/learn/how-to-set-family-goals-that-kids-actually-follow',
        '/de/artikel/familienziele-setzen-die-kinder-wirklich-einhalten',
    ];

    public function test_article_sync_creates_the_new_guides_in_all_three_languages(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();

        foreach (self::NEW_ARTICLES as $key => $translations) {
            [$category, $image] = explode('|', $key);
            $this->assertFileExists(public_path($image));

            $articleIds = [];

            foreach ($translations as [$locale, $slug, $url]) {
                $translation = ArticleTranslation::query()
                    ->where('locale', $locale)
                    ->where('slug', $slug)
                    ->with('article')
                    ->firstOrFail();

                $articleIds[] = $translation->article_id;

                $this->assertSame($category, $translation->article->category);
                $this->assertSame($image, $translation->article->featured_image);
                $this->assertNotEmpty($translation->excerpt);
                $this->assertNotEmpty($translation->meta_title);
                $this->assertLessThanOrEqual(160, mb_strlen($translation->meta_description));
                $this->assertCount(3, $translation->faqs);

                $this->get($url)
                    ->assertOk()
                    ->assertInertia(fn (Assert $page) => $page
                        ->component('Articles/Show')
                        ->where('article.slug', $slug)
                        ->where('article.category', $category)
                        ->where('seo.locale', $locale)
                        ->has('article.faqs', 3)
                        ->has('relatedArticles', 3));
            }

            $this->assertCount(1, array_unique($articleIds), "{$translations[1][1]} must share one article across locales.");
        }
    }

    public function test_the_practical_guides_have_german_versions(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();

        foreach (self::GERMAN_PRACTICAL_GUIDES as $germanSlug => $englishSlug) {
            $english = ArticleTranslation::query()
                ->where('locale', 'en')
                ->where('slug', $englishSlug)
                ->firstOrFail();

            $german = ArticleTranslation::query()
                ->where('locale', 'de')
                ->where('slug', $germanSlug)
                ->firstOrFail();

            $this->assertSame($english->article_id, $german->article_id);
            $this->assertNotEmpty($german->meta_title);
            $this->assertLessThanOrEqual(160, mb_strlen($german->meta_description));
            $this->assertCount(3, $german->faqs);

            $this->get("/de/artikel/{$germanSlug}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Articles/Show')
                    ->where('article.slug', $germanSlug)
                    ->where('seo.locale', 'de')
                    ->has('article.faqs', 3)
                    ->has('relatedArticles', 3));
        }
    }

    public function test_the_routine_hub_links_to_its_age_guides_in_every_language(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();

        $hubs = [
            ['lt', 'vaiku-dienos-rutina-pagal-amziu', [
                '/lt/straipsniai/dienotvarke-6-8-metu-vaikui',
                '/lt/straipsniai/dienotvarke-10-13-metu-vaikui',
                '/lt/straipsniai/rutina-po-pamoku-vaikams',
                '/lt/straipsniai/dienotvarke-4-5-metu-vaikui',
                '/lt/straipsniai/kada-vaikas-turi-eiti-miegoti-pagal-amziu',
            ]],
            ['en', 'daily-routine-for-kids-by-age', [
                '/learn/daily-schedule-for-6-to-8-year-olds',
                '/learn/daily-routine-for-10-to-13-year-olds',
                '/learn/after-school-routine-for-kids',
                '/learn/daily-schedule-for-4-and-5-year-olds',
                '/learn/bedtime-by-age-chart-for-kids',
            ]],
            ['de', 'tagesablauf-fuer-kinder-nach-alter', [
                '/de/artikel/tagesablauf-fuer-6-bis-8-jaehrige',
                '/de/artikel/tagesablauf-fuer-10-bis-13-jaehrige',
                '/de/artikel/nachmittagsroutine-nach-der-schule',
                '/de/artikel/tagesablauf-fuer-4-bis-5-jaehrige',
                '/de/artikel/schlafenszeit-kinder-tabelle-nach-alter',
            ]],
        ];

        foreach ($hubs as [$locale, $slug, $links]) {
            $body = ArticleTranslation::query()
                ->where('locale', $locale)
                ->where('slug', $slug)
                ->firstOrFail()
                ->body;

            foreach ($links as $link) {
                $this->assertStringContainsString("]({$link})", $body);
            }
        }
    }

    public function test_every_internal_link_in_the_new_texts_opens_a_page_in_the_same_language(): void
    {
        $this->seed(ArticleSeeder::class);
        $this->artisan('articles:sync')->assertSuccessful();

        $slugs = array_keys(self::GERMAN_PRACTICAL_GUIDES);
        foreach (self::NEW_ARTICLES as $translations) {
            foreach ($translations as [, $slug]) {
                $slugs[] = $slug;
            }
        }

        $prefixes = ['lt' => '/lt/', 'de' => '/de/'];
        $checked = [];
        $missing = [];

        foreach (ArticleTranslation::query()->whereIn('slug', $slugs)->get() as $translation) {
            preg_match_all('/\]\((\/[^)\s]*)\)/', $translation->body, $matches);
            $this->assertNotEmpty($matches[1], "{$translation->slug} has no internal links.");

            foreach (array_unique($matches[1]) as $link) {
                if (isset($prefixes[$translation->locale])) {
                    $this->assertStringStartsWith($prefixes[$translation->locale], $link, "{$translation->slug} links outside its language: {$link}");
                } else {
                    $this->assertDoesNotMatchRegularExpression('#^/(lt|de)/#', $link, "{$translation->slug} links outside its language: {$link}");
                }

                if (isset($checked[$link])) {
                    continue;
                }

                $checked[$link] = true;

                if (in_array($link, self::LIVE_ONLY_LINKS, true)) {
                    continue;
                }

                if ($this->get($link)->getStatusCode() !== 200) {
                    $missing[] = "{$translation->slug} -> {$link}";
                }
            }
        }

        $this->assertSame([], $missing, 'Links to pages that do not open.');
    }

    public function test_the_new_texts_use_no_long_dashes(): void
    {
        $this->artisan('articles:sync')->assertSuccessful();

        $slugs = array_keys(self::GERMAN_PRACTICAL_GUIDES);
        foreach (self::NEW_ARTICLES as $translations) {
            foreach ($translations as [, $slug]) {
                $slugs[] = $slug;
            }
        }

        foreach (ArticleTranslation::query()->whereIn('slug', $slugs)->get() as $translation) {
            $copy = implode(' ', [
                $translation->title,
                $translation->excerpt,
                $translation->meta_title,
                $translation->meta_description,
                $translation->body,
                json_encode($translation->faqs, JSON_UNESCAPED_UNICODE),
            ]);

            $this->assertDoesNotMatchRegularExpression('/\x{2013}|\x{2014}/u', $copy, "{$translation->slug} contains a dash.");
        }
    }
}
