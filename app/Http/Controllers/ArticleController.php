<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Support\ArticleStructuredData;
use App\Support\SeoTranslations;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ArticleController extends Controller
{
    /**
     * Paginated list of published articles.
     */
    public function index(string $locale): Response
    {
        return $this->renderArticleIndex($locale);
    }

    /**
     * Category-specific article list.
     */
    public function category(string $categorySlug, string $locale): Response
    {
        $category = $this->categoryFromSlug($categorySlug, $locale);

        if (! $category) {
            abort(404);
        }

        return $this->renderArticleIndex($locale, $category);
    }

    private function renderArticleIndex(string $locale, ?string $category = null): Response
    {
        $allArticles = Article::published()
            ->forLocale($locale)
            ->with('translations')
            ->when($category, fn ($query) => $query->where('category', $category))
            ->orderByDesc('published_at')
            ->get();

        $rank = array_flip($this->getArticleIndexPriority($locale));
        $allArticles = $allArticles
            ->sort(function (Article $a, Article $b) use ($rank, $locale) {
                $aRank = $rank[$a->slug($locale) ?? ''] ?? 9999;
                $bRank = $rank[$b->slug($locale) ?? ''] ?? 9999;

                if ($aRank !== $bRank) {
                    return $aRank <=> $bRank;
                }

                return ($b->published_at?->timestamp ?? 0) <=> ($a->published_at?->timestamp ?? 0);
            })
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 12;
        $articles = new LengthAwarePaginator(
            $allArticles
                ->forPage($page, $perPage)
                ->values()
                ->map(fn (Article $article) => $this->mapArticleCard($article, $locale)),
            $allArticles->count(),
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'query' => request()->query(),
            ]
        );

        $categorySeo = $category ? $this->getCategorySeo($category, $locale) : null;

        return Inertia::render('Articles/Index', [
            'articles' => $articles,
            'categories' => $this->getCategoryNavigation($locale),
            'activeCategory' => $category,
            'indexTitle' => $categorySeo['heading'] ?? null,
            'indexLead' => $categorySeo['lead'] ?? null,
            'seo' => [
                'locale' => $locale,
                'pageKey' => $category ? 'articles-category' : 'articles',
                'alternates' => $category ? $this->buildCategoryAlternates($category) : $this->buildIndexAlternates(),
                'canonical' => $category ? $this->categoryUrl($locale, $category) : Article::indexUrl($locale),
                ...($categorySeo
                    ? ['metaTitle' => $categorySeo['metaTitle'] ?? null, 'metaDescription' => $categorySeo['metaDescription'] ?? null]
                    : SeoTranslations::meta('articles', $locale)),
            ],
        ]);
    }

    /**
     * Single article view.
     */
    public function show(string $slug, string $locale): Response
    {
        $article = $this->findBySlug($slug, $locale);

        if (! $article) {
            abort(404);
        }

        $body = $article->body($locale);
        $bodyHtml = Str::markdown($body);
        $readingTime = max(1, (int) ceil(str_word_count(strip_tags($body)) / 200));
        $currentSlug = $article->slug($locale) ?? $slug;

        $related = $this->getClusterRelatedArticles($currentSlug, $locale, $article->id);

        // Fill remaining slots with same-category or recent articles if needed.
        if ($related->count() < 3) {
            $exclude = $related->pluck('id')->push($article->id);
            $fillerQuery = Article::published()
                ->whereNotIn('id', $exclude)
                ->forLocale($locale);

            if ($article->category) {
                $fillerQuery->where('category', $article->category);
            }

            $filler = $fillerQuery
                ->with('translations')
                ->orderByDesc('published_at')
                ->limit(3 - $related->count())
                ->get();

            if ($filler->count() < (3 - $related->count())) {
                $exclude = $related->pluck('id')->concat($filler->pluck('id'))->push($article->id);
                $recent = Article::published()
                    ->whereNotIn('id', $exclude)
                    ->forLocale($locale)
                    ->with('translations')
                    ->orderByDesc('published_at')
                    ->limit(3 - $related->count() - $filler->count())
                    ->get();

                $filler = $filler->concat($recent);
            }

            $related = $related->concat($filler);
        }

        $related = $related->map(fn (Article $a) => $this->mapArticleCard($a, $locale));

        $articleProps = [
            'slug' => $currentSlug,
            'title' => $article->title($locale),
            'body' => $bodyHtml,
            'excerpt' => $article->excerpt($locale),
            'featured_image' => $article->featured_image,
            'published_at' => $article->published_at?->toISOString(),
            'updated_at' => $article->updated_at?->toISOString(),
            'faqs' => $article->faqs($locale),
            'reading_time' => $readingTime,
            'category' => $article->category,
            'category_url' => $article->category ? $this->categoryUrl($locale, $article->category) : null,
        ];

        $seoProps = [
            'locale' => $locale,
            'pageKey' => 'article',
            'alternates' => $this->buildShowAlternates($article),
            'canonical' => $article->getUrl($locale),
            'metaTitle' => $article->metaTitle($locale),
            'metaDescription' => $article->metaDescription($locale),
            'ogType' => 'article',
        ];

        return Inertia::render('Articles/Show', [
            'article' => $articleProps,
            'relatedArticles' => $related,
            'seo' => $seoProps,
            // Rendered into the page head by app.blade.php, so search engines read
            // it without having to run our JavaScript first.
            'structuredData' => ArticleStructuredData::build($articleProps, $seoProps, $related->all()),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  Helpers */
    /* ------------------------------------------------------------------ */

    private function findBySlug(string $slug, string $locale): ?Article
    {
        return Article::published()
            ->with('translations')
            ->whereHas('translations', fn ($q) => $q->where('locale', $locale)->where('slug', $slug))
            ->first();
    }

    private function mapArticleCard(Article $article, string $locale): array
    {
        $body = $article->body($locale);

        return [
            'title' => $article->title($locale),
            'excerpt' => $article->excerpt($locale),
            'featured_image' => $article->featured_image,
            'published_at' => $article->published_at?->toISOString(),
            'url' => $article->getUrl($locale),
            'reading_time' => max(1, (int) ceil(str_word_count(strip_tags($body)) / 200)),
            'category' => $article->category,
        ];
    }

    private function getClusterRelatedArticles(string $slug, string $locale, int $articleId)
    {
        $slugs = $this->getClusterRelatedSlugs($slug, $locale);

        if (empty($slugs)) {
            return collect();
        }

        $articles = Article::published()
            ->where('id', '!=', $articleId)
            ->whereHas('translations', fn ($q) => $q
                ->where('locale', $locale)
                ->whereIn('slug', $slugs))
            ->with('translations')
            ->get();

        return collect($slugs)
            ->map(fn (string $relatedSlug) => $articles->first(fn (Article $article) => $article->slug($locale) === $relatedSlug))
            ->filter()
            ->values()
            ->take(3);
    }

    private function getClusterRelatedSlugs(string $slug, string $locale): array
    {
        $clusters = [
            'lt' => [
                'motyvacine-lentele-vaikams' => [
                    'tasku-sistema-vaikams',
                    'nepiniginiai-atlygiai-vaikams-idejos',
                    'namu-ruosos-darbai-pagal-vaiko-amziu',
                ],
                'vaiku-dienos-rutina-pagal-amziu' => [
                    'dienotvarke-6-8-metu-vaikui',
                    'dienotvarke-10-13-metu-vaikui',
                    'rutina-po-pamoku-vaikams',
                ],
                'dienotvarke-6-8-metu-vaikui' => [
                    'vaiku-dienos-rutina-pagal-amziu',
                    'rutina-po-pamoku-vaikams',
                    'kada-vaikas-turi-eiti-miegoti-pagal-amziu',
                ],
                'dienotvarke-10-13-metu-vaikui' => [
                    'vaiku-dienos-rutina-pagal-amziu',
                    'rutina-po-pamoku-vaikams',
                    'pareigu-programele-paaugliams',
                ],
                'rutina-po-pamoku-vaikams' => [
                    'dienotvarke-6-8-metu-vaikui',
                    'dienotvarke-10-13-metu-vaikui',
                    'kaip-ismokyti-vaika-mokytis-savarankiskai',
                ],
                'ka-vaikas-gali-daryti-pats-pagal-amziu' => [
                    'vaiko-savarankiskumo-ugdymas-praktiniai-patarimai',
                    'namu-ruosos-darbai-pagal-vaiko-amziu',
                    'dienotvarke-4-5-metu-vaikui',
                ],
                'kaip-ismokyti-vaika-mokytis-savarankiskai' => [
                    'rutina-po-pamoku-vaikams',
                    'vaiku-motyvacija-mokytis-ka-daryti-kai-nesinori',
                    'vaiko-tikslai-mokslo-metams-pagal-klase',
                ],
                'kada-vaikas-turi-eiti-miegoti-pagal-amziu' => [
                    'vakaro-rutina-vaikams-kaip-uzbaigti-diena-be-streso',
                    'vaiku-dienos-rutina-pagal-amziu',
                    'dienotvarke-6-8-metu-vaikui',
                ],
                'pareigu-programele-paaugliams' => [
                    'kaip-issirinkti-programeles-namu-darbams-vaikams',
                    'rutinos-programele-vaikams-kaip-issirinkti',
                    'dienotvarke-10-13-metu-vaikui',
                ],
                'kaip-issirinkti-programeles-namu-darbams-vaikams' => [
                    'pareigu-programele-paaugliams',
                    'joon-busykid-homey-alternatyvos-seimai',
                    'tasku-sistema-vaikams',
                ],
                'dienotvarke-4-5-metu-vaikui' => [
                    'vaiku-dienos-rutina-pagal-amziu',
                    'kada-vaikas-turi-eiti-miegoti-pagal-amziu',
                    'dienotvarke-6-8-metu-vaikui',
                ],
                'nauju-metu-tikslai-vaikams-pavyzdziai-pagal-amziu' => [
                    'smart-tikslu-vaikams-pavyzdziai',
                    'kalediniai-tikslai-seimai-kaip-prasmingai-praleisti-sventes',
                    'vaiko-tikslai-mokslo-metams-pagal-klase',
                ],
                'ziemos-atostogu-dienotvarke-vaikams' => [
                    'kada-vaikas-turi-eiti-miegoti-pagal-amziu',
                    'kaledines-dovanos-vaikams-pagal-amziu',
                    'kalediniai-tikslai-seimai-kaip-prasmingai-praleisti-sventes',
                ],
                'kalediniai-tikslai-seimai-kaip-prasmingai-praleisti-sventes' => [
                    'kaledines-dovanos-vaikams-pagal-amziu',
                    'ziemos-atostogu-dienotvarke-vaikams',
                    'nauju-metu-tikslai-vaikams-pavyzdziai-pagal-amziu',
                ],
                'kaledines-dovanos-vaikams-pagal-amziu' => [
                    'apdovanojimu-idejos-vaikams-pagal-amziu',
                    'kalediniai-tikslai-seimai-kaip-prasmingai-praleisti-sventes',
                    'ziemos-atostogu-dienotvarke-vaikams',
                ],
                'apdovanojimu-idejos-vaikams-pagal-amziu' => [
                    'tasku-sistema-vaikams',
                    'nepiniginiai-atlygiai-vaikams-idejos',
                    'kaledines-dovanos-vaikams-pagal-amziu',
                ],
                'ryto-rutina-10-13-metu-vaikui' => [
                    'dienotvarke-10-13-metu-vaikui',
                    'kada-vaikas-turi-eiti-miegoti-pagal-amziu',
                    'ryto-rutina-vaikams-zingsnis-po-zingsnio',
                ],
                'rutinos-programele-vaikams-kaip-issirinkti' => [
                    'pareigu-programele-paaugliams',
                    'kaip-issirinkti-programeles-namu-darbams-vaikams',
                    'vaiku-dienos-rutina-pagal-amziu',
                ],
                'vaiko-tikslai-mokslo-metams-pagal-klase' => [
                    'smart-tikslu-vaikams-pavyzdziai',
                    'kaip-kelti-tikslus-vaikams-smart-metodas',
                    'vaiko-pasiruosimas-naujiems-mokslo-metams',
                ],
                'tasku-sistema-vaikams' => [
                    'motyvacine-lentele-vaikams',
                    'apdovanojimu-idejos-vaikams-pagal-amziu',
                    'ar-verta-atlyginti-vaikams-uz-namu-darbus',
                ],
                'kaip-ismokyti-vaika-taupyti' => [
                    'kisenpinigiai-vaikams-nuo-keliu-metu-pradeti',
                    'seimos-biudzetas-kaip-itraukti-vaikus',
                    'tasku-sistema-vaikams',
                ],
                'pareigu-paskirstymas-keliems-vaikams' => [
                    'namu-ruosos-darbai-pagal-vaiko-amziu',
                    'tasku-sistema-vaikams',
                    'kaip-motyvuoti-vaika-atlikti-namu-ruosos-darbus',
                ],
                'seimos-susirinkimas-savaites-planui' => [
                    'vaiku-dienos-rutina-pagal-amziu',
                    'kaip-kelti-seimos-tikslus-kuriu-vaikai-is-tiesu-laikosi',
                    'pareigu-paskirstymas-keliems-vaikams',
                ],
                'nepiniginiai-atlygiai-vaikams-idejos' => [
                    'tasku-sistema-vaikams',
                    'apdovanojimu-idejos-vaikams-pagal-amziu',
                    'motyvacine-lentele-vaikams',
                ],
                'kaip-kelti-seimos-tikslus-kuriu-vaikai-is-tiesu-laikosi' => [
                    'kaip-kelti-tikslus-vaikams-smart-metodas',
                    'kaip-padeti-vaikui-susikurti-gerus-iprocius',
                    'ar-verta-atlyginti-vaikams-uz-namu-darbus',
                ],
                'kaip-kelti-tikslus-vaikams-smart-metodas' => [
                    'smart-tikslu-vaikams-pavyzdziai',
                    'tikslu-kelimo-veiklos-vaikams',
                    'smart-tikslu-darbo-lapas-vaikams',
                ],
                'smart-tikslu-vaikams-pavyzdziai' => [
                    'kaip-kelti-tikslus-vaikams-smart-metodas',
                    'tikslu-kelimo-veiklos-vaikams',
                    'smart-tikslu-darbo-lapas-vaikams',
                ],
                'tikslu-kelimo-veiklos-vaikams' => [
                    'kaip-kelti-tikslus-vaikams-smart-metodas',
                    'smart-tikslu-vaikams-pavyzdziai',
                    'smart-tikslu-darbo-lapas-vaikams',
                ],
                'smart-tikslu-darbo-lapas-vaikams' => [
                    'kaip-kelti-tikslus-vaikams-smart-metodas',
                    'smart-tikslu-vaikams-pavyzdziai',
                    'tikslu-kelimo-veiklos-vaikams',
                ],
                'kaip-motyvuoti-vaikus-atlikti-namu-darbus-be-nuolatinio-priminejimo' => [
                    'namu-ruosos-darbai-pagal-vaiko-amziu',
                    'ar-verta-atlyginti-vaikams-uz-namu-darbus',
                    'ryto-rutina-vaikams-zingsnis-po-zingsnio',
                ],
                'kaip-motyvuoti-vaika-atlikti-namu-ruosos-darbus' => [
                    'namu-ruosos-darbai-pagal-vaiko-amziu',
                    'ar-verta-atlyginti-vaikams-uz-namu-darbus',
                    'kaip-motyvuoti-vaikus-atlikti-namu-darbus-be-nuolatinio-priminejimo',
                ],
                'namu-ruosos-darbai-pagal-vaiko-amziu' => [
                    'kaip-motyvuoti-vaika-atlikti-namu-ruosos-darbus',
                    'kaip-motyvuoti-vaikus-atlikti-namu-darbus-be-nuolatinio-priminejimo',
                    'ar-verta-atlyginti-vaikams-uz-namu-darbus',
                ],
                'ar-verta-atlyginti-vaikams-uz-namu-darbus' => [
                    'tasku-sistema-vaikams',
                    'motyvacine-lentele-vaikams',
                    'kisenpinigiai-vaikams-nuo-keliu-metu-pradeti',
                ],
                'ryto-rutina-vaikams-zingsnis-po-zingsnio' => [
                    'vaiku-dienos-rutina-pagal-amziu',
                    'ryto-rutina-10-13-metu-vaikui',
                    'vakaro-rutina-vaikams-kaip-uzbaigti-diena-be-streso',
                ],
                'vakaro-rutina-vaikams-kaip-uzbaigti-diena-be-streso' => [
                    'kada-vaikas-turi-eiti-miegoti-pagal-amziu',
                    'vaiku-dienos-rutina-pagal-amziu',
                    'ryto-rutina-vaikams-zingsnis-po-zingsnio',
                ],
                'kaip-padeti-vaikui-susikurti-gerus-iprocius' => [
                    'vaiku-dienos-rutina-pagal-amziu',
                    'ryto-rutina-vaikams-zingsnis-po-zingsnio',
                    'vakaro-rutina-vaikams-kaip-uzbaigti-diena-be-streso',
                ],
                'ekranu-laikas-vaikams-kiek-ir-kaip' => [
                    'vaiku-ekrano-laikas-ka-sako-specialistai',
                    'vaiku-saugumas-internete-ka-turi-zinoti-tevai',
                    'kaip-padeti-vaikui-susikurti-gerus-iprocius',
                ],
                'vaiku-ekrano-laikas-ka-sako-specialistai' => [
                    'ekranu-laikas-vaikams-kiek-ir-kaip',
                    'vaiku-saugumas-internete-ka-turi-zinoti-tevai',
                    'kaip-padeti-vaikui-susikurti-gerus-iprocius',
                ],
                'vaiku-saugumas-internete-ka-turi-zinoti-tevai' => [
                    'ekranu-laikas-vaikams-kiek-ir-kaip',
                    'vaiku-ekrano-laikas-ka-sako-specialistai',
                    'vaiko-emocijos-kaip-kalbeti-apie-jausmus',
                ],
                'kisenpinigiai-vaikams-nuo-keliu-metu-pradeti' => [
                    'kaip-ismokyti-vaika-taupyti',
                    'seimos-biudzetas-kaip-itraukti-vaikus',
                    'ar-verta-atlyginti-vaikams-uz-namu-darbus',
                ],
                'seimos-biudzetas-kaip-itraukti-vaikus' => [
                    'kisenpinigiai-vaikams-nuo-keliu-metu-pradeti',
                    'ar-verta-atlyginti-vaikams-uz-namu-darbus',
                    'vaiko-savarankiskumo-ugdymas-praktiniai-patarimai',
                ],
                'vaiko-savarankiskumo-ugdymas-praktiniai-patarimai' => [
                    'ka-vaikas-gali-daryti-pats-pagal-amziu',
                    'namu-ruosos-darbai-pagal-vaiko-amziu',
                    'kaip-padeti-vaikui-susikurti-gerus-iprocius',
                ],
                'kaip-paruosti-vaika-mokyklai-pilnas-gidas' => [
                    'vaiko-pasiruosimas-naujiems-mokslo-metams',
                    'vaiku-motyvacija-mokytis-ka-daryti-kai-nesinori',
                    'ryto-rutina-vaikams-zingsnis-po-zingsnio',
                ],
                'vaiko-pasiruosimas-naujiems-mokslo-metams' => [
                    'kaip-paruosti-vaika-mokyklai-pilnas-gidas',
                    'vaiku-motyvacija-mokytis-ka-daryti-kai-nesinori',
                    'ryto-rutina-vaikams-zingsnis-po-zingsnio',
                ],
                'vaiku-motyvacija-mokytis-ka-daryti-kai-nesinori' => [
                    'kaip-ismokyti-vaika-mokytis-savarankiskai',
                    'kaip-padeti-vaikui-susikurti-gerus-iprocius',
                    'kaip-paruosti-vaika-mokyklai-pilnas-gidas',
                ],
            ],
            'en' => [
                'reward-chart-for-kids-that-works' => [
                    'point-system-for-kids',
                    'non-cash-rewards-for-kids',
                    'age-appropriate-chores-for-kids',
                ],
                'daily-routine-for-kids-by-age' => [
                    'daily-schedule-for-6-to-8-year-olds',
                    'daily-routine-for-10-to-13-year-olds',
                    'after-school-routine-for-kids',
                ],
                'daily-schedule-for-6-to-8-year-olds' => [
                    'daily-routine-for-kids-by-age',
                    'after-school-routine-for-kids',
                    'bedtime-by-age-chart-for-kids',
                ],
                'daily-routine-for-10-to-13-year-olds' => [
                    'daily-routine-for-kids-by-age',
                    'after-school-routine-for-kids',
                    'chore-app-for-tweens-and-teens',
                ],
                'after-school-routine-for-kids' => [
                    'daily-schedule-for-6-to-8-year-olds',
                    'daily-routine-for-10-to-13-year-olds',
                    'how-to-teach-a-child-to-study-independently',
                ],
                'what-kids-can-do-on-their-own-by-age' => [
                    'building-child-independence-practical-tips',
                    'age-appropriate-chores-for-kids',
                    'daily-schedule-for-4-and-5-year-olds',
                ],
                'how-to-teach-a-child-to-study-independently' => [
                    'after-school-routine-for-kids',
                    'kids-motivation-to-study-what-to-do-when-they-dont-want-to',
                    'goals-for-my-child-this-school-year',
                ],
                'bedtime-by-age-chart-for-kids' => [
                    'evening-routine-for-kids-how-to-end-the-day-without-stress',
                    'daily-routine-for-kids-by-age',
                    'daily-schedule-for-6-to-8-year-olds',
                ],
                'chore-app-for-tweens-and-teens' => [
                    'how-to-choose-a-chore-app-for-kids',
                    'routine-app-for-kids-how-to-choose',
                    'daily-routine-for-10-to-13-year-olds',
                ],
                'how-to-choose-a-chore-app-for-kids' => [
                    'chore-app-for-tweens-and-teens',
                    'joon-busykid-homey-alternatives-for-families',
                    'point-system-for-kids',
                ],
                'daily-schedule-for-4-and-5-year-olds' => [
                    'daily-routine-for-kids-by-age',
                    'bedtime-by-age-chart-for-kids',
                    'daily-schedule-for-6-to-8-year-olds',
                ],
                'new-years-goals-for-kids-examples-by-age' => [
                    'smart-goals-for-kids-examples',
                    'christmas-family-goals-meaningful-holidays-with-kids',
                    'goals-for-my-child-this-school-year',
                ],
                'winter-break-schedule-for-kids' => [
                    'bedtime-by-age-chart-for-kids',
                    'christmas-gifts-for-kids-by-age',
                    'christmas-family-goals-meaningful-holidays-with-kids',
                ],
                'christmas-family-goals-meaningful-holidays-with-kids' => [
                    'christmas-gifts-for-kids-by-age',
                    'winter-break-schedule-for-kids',
                    'new-years-goals-for-kids-examples-by-age',
                ],
                'christmas-gifts-for-kids-by-age' => [
                    'reward-ideas-for-kids-by-age',
                    'christmas-family-goals-meaningful-holidays-with-kids',
                    'winter-break-schedule-for-kids',
                ],
                'reward-ideas-for-kids-by-age' => [
                    'point-system-for-kids',
                    'non-cash-rewards-for-kids',
                    'christmas-gifts-for-kids-by-age',
                ],
                'morning-routine-for-10-to-13-year-olds' => [
                    'daily-routine-for-10-to-13-year-olds',
                    'bedtime-by-age-chart-for-kids',
                    'morning-routine-for-kids-step-by-step',
                ],
                'routine-app-for-kids-how-to-choose' => [
                    'chore-app-for-tweens-and-teens',
                    'how-to-choose-a-chore-app-for-kids',
                    'daily-routine-for-kids-by-age',
                ],
                'goals-for-my-child-this-school-year' => [
                    'smart-goals-for-kids-examples',
                    'how-to-set-goals-for-kids-smart-method',
                    'preparing-your-child-for-the-new-school-year',
                ],
                'point-system-for-kids' => [
                    'reward-chart-for-kids-that-works',
                    'reward-ideas-for-kids-by-age',
                    'should-you-reward-kids-for-chores',
                ],
                'how-to-teach-kids-to-save-money' => [
                    'allowance-for-kids-when-to-start',
                    'family-budget-how-to-involve-kids-in-financial-planning',
                    'point-system-for-kids',
                ],
                'how-to-divide-chores-between-siblings' => [
                    'age-appropriate-chores-for-kids',
                    'point-system-for-kids',
                    'how-to-motivate-kids-to-do-chores',
                ],
                'family-meeting-agenda-for-kids' => [
                    'daily-routine-for-kids-by-age',
                    'how-to-set-family-goals-that-kids-actually-follow',
                    'how-to-divide-chores-between-siblings',
                ],
                'non-cash-rewards-for-kids' => [
                    'point-system-for-kids',
                    'reward-ideas-for-kids-by-age',
                    'reward-chart-for-kids-that-works',
                ],
                'how-to-set-family-goals-that-kids-actually-follow' => [
                    'how-to-set-goals-for-kids-smart-method',
                    'how-to-help-kids-build-good-habits',
                    'should-you-reward-kids-for-chores',
                ],
                'how-to-set-goals-for-kids-smart-method' => [
                    'smart-goals-for-kids-examples',
                    'goal-setting-activities-for-kids',
                    'goal-setting-worksheet-for-kids',
                ],
                'smart-goals-for-kids-examples' => [
                    'how-to-set-goals-for-kids-smart-method',
                    'goal-setting-activities-for-kids',
                    'goal-setting-worksheet-for-kids',
                ],
                'goal-setting-activities-for-kids' => [
                    'how-to-set-goals-for-kids-smart-method',
                    'smart-goals-for-kids-examples',
                    'goal-setting-worksheet-for-kids',
                ],
                'goal-setting-worksheet-for-kids' => [
                    'how-to-set-goals-for-kids-smart-method',
                    'smart-goals-for-kids-examples',
                    'goal-setting-activities-for-kids',
                ],
                'how-to-motivate-kids-to-do-chores-without-nagging' => [
                    'age-appropriate-chores-for-kids',
                    'should-you-reward-kids-for-chores',
                    'morning-routine-for-kids-step-by-step',
                ],
                'how-to-motivate-kids-to-do-chores' => [
                    'age-appropriate-chores-for-kids',
                    'should-you-reward-kids-for-chores',
                    'how-to-motivate-kids-to-do-chores-without-nagging',
                ],
                'age-appropriate-chores-for-kids' => [
                    'how-to-motivate-kids-to-do-chores',
                    'how-to-motivate-kids-to-do-chores-without-nagging',
                    'should-you-reward-kids-for-chores',
                ],
                'should-you-reward-kids-for-chores' => [
                    'point-system-for-kids',
                    'reward-chart-for-kids-that-works',
                    'allowance-for-kids-when-to-start',
                ],
                'morning-routine-for-kids-step-by-step' => [
                    'daily-routine-for-kids-by-age',
                    'morning-routine-for-10-to-13-year-olds',
                    'evening-routine-for-kids-how-to-end-the-day-without-stress',
                ],
                'evening-routine-for-kids-how-to-end-the-day-without-stress' => [
                    'bedtime-by-age-chart-for-kids',
                    'daily-routine-for-kids-by-age',
                    'morning-routine-for-kids-step-by-step',
                ],
                'how-to-help-kids-build-good-habits' => [
                    'daily-routine-for-kids-by-age',
                    'morning-routine-for-kids-step-by-step',
                    'evening-routine-for-kids-how-to-end-the-day-without-stress',
                ],
                'screen-time-for-kids-how-much-and-how' => [
                    'kids-screen-time-what-experts-and-research-say',
                    'kids-online-safety-what-every-parent-needs-to-know',
                    'how-to-help-kids-build-good-habits',
                ],
                'kids-screen-time-what-experts-and-research-say' => [
                    'screen-time-for-kids-how-much-and-how',
                    'kids-online-safety-what-every-parent-needs-to-know',
                    'how-to-help-kids-build-good-habits',
                ],
                'kids-online-safety-what-every-parent-needs-to-know' => [
                    'screen-time-for-kids-how-much-and-how',
                    'kids-screen-time-what-experts-and-research-say',
                    'childrens-emotions-how-to-talk-about-feelings',
                ],
                'allowance-for-kids-when-to-start' => [
                    'how-to-teach-kids-to-save-money',
                    'family-budget-how-to-involve-kids-in-financial-planning',
                    'should-you-reward-kids-for-chores',
                ],
                'family-budget-how-to-involve-kids-in-financial-planning' => [
                    'allowance-for-kids-when-to-start',
                    'should-you-reward-kids-for-chores',
                    'building-child-independence-practical-tips',
                ],
                'building-child-independence-practical-tips' => [
                    'what-kids-can-do-on-their-own-by-age',
                    'age-appropriate-chores-for-kids',
                    'how-to-help-kids-build-good-habits',
                ],
                'how-to-prepare-your-child-for-school-complete-guide' => [
                    'preparing-your-child-for-the-new-school-year',
                    'kids-motivation-to-study-what-to-do-when-they-dont-want-to',
                    'morning-routine-for-kids-step-by-step',
                ],
                'preparing-your-child-for-the-new-school-year' => [
                    'how-to-prepare-your-child-for-school-complete-guide',
                    'kids-motivation-to-study-what-to-do-when-they-dont-want-to',
                    'morning-routine-for-kids-step-by-step',
                ],
                'kids-motivation-to-study-what-to-do-when-they-dont-want-to' => [
                    'how-to-teach-a-child-to-study-independently',
                    'how-to-help-kids-build-good-habits',
                    'how-to-prepare-your-child-for-school-complete-guide',
                ],
                'childrens-emotions-how-to-talk-about-feelings' => [
                    'child-tantrums-and-anger-how-to-respond',
                    'positive-parenting-how-to-discipline-without-punishment',
                    'how-to-help-kids-build-good-habits',
                ],
                'positive-parenting-how-to-discipline-without-punishment' => [
                    'childrens-emotions-how-to-talk-about-feelings',
                    'child-tantrums-and-anger-how-to-respond',
                    'how-to-help-kids-build-good-habits',
                ],
            ],
            'de' => [
                'familienziele-setzen-die-kinder-wirklich-einhalten' => [
                    'ziele-setzen-fuer-kinder-smart-methode',
                    'kindern-helfen-gute-gewohnheiten-aufzubauen',
                    'kinder-fuer-hausarbeit-belohnen-pro-und-contra',
                ],
                'ziele-setzen-fuer-kinder-smart-methode' => [
                    'smart-ziele-fuer-kinder-beispiele',
                    'ziele-setzen-mit-kindern-uebungen',
                    'smart-ziele-arbeitsblatt-fuer-kinder',
                ],
                'smart-ziele-fuer-kinder-beispiele' => [
                    'ziele-setzen-fuer-kinder-smart-methode',
                    'ziele-setzen-mit-kindern-uebungen',
                    'smart-ziele-arbeitsblatt-fuer-kinder',
                ],
                'ziele-setzen-mit-kindern-uebungen' => [
                    'ziele-setzen-fuer-kinder-smart-methode',
                    'smart-ziele-fuer-kinder-beispiele',
                    'smart-ziele-arbeitsblatt-fuer-kinder',
                ],
                'smart-ziele-arbeitsblatt-fuer-kinder' => [
                    'ziele-setzen-fuer-kinder-smart-methode',
                    'smart-ziele-fuer-kinder-beispiele',
                    'ziele-setzen-mit-kindern-uebungen',
                ],
                'tagesablauf-fuer-kinder-nach-alter' => [
                    'tagesablauf-fuer-6-bis-8-jaehrige',
                    'tagesablauf-fuer-10-bis-13-jaehrige',
                    'nachmittagsroutine-nach-der-schule',
                ],
                'tagesablauf-fuer-6-bis-8-jaehrige' => [
                    'tagesablauf-fuer-kinder-nach-alter',
                    'nachmittagsroutine-nach-der-schule',
                    'schlafenszeit-kinder-tabelle-nach-alter',
                ],
                'tagesablauf-fuer-10-bis-13-jaehrige' => [
                    'tagesablauf-fuer-kinder-nach-alter',
                    'nachmittagsroutine-nach-der-schule',
                    'aufgaben-app-fuer-teenager',
                ],
                'nachmittagsroutine-nach-der-schule' => [
                    'tagesablauf-fuer-6-bis-8-jaehrige',
                    'tagesablauf-fuer-10-bis-13-jaehrige',
                    'selbststaendig-lernen-hausaufgaben-routine',
                ],
                'was-kinder-in-welchem-alter-allein-koennen' => [
                    'selbststaendigkeit-bei-kindern-foerdern-praktische-tipps',
                    'altersgerechte-aufgaben-fuer-kinder',
                    'tagesablauf-fuer-4-bis-5-jaehrige',
                ],
                'selbststaendig-lernen-hausaufgaben-routine' => [
                    'nachmittagsroutine-nach-der-schule',
                    'lernmotivation-bei-kindern-was-tun-wenn-sie-nicht-wollen',
                    'ziele-fuer-mein-kind-im-schuljahr',
                ],
                'schlafenszeit-kinder-tabelle-nach-alter' => [
                    'abendroutine-fuer-kinder-stressfrei-den-tag-beenden',
                    'tagesablauf-fuer-kinder-nach-alter',
                    'tagesablauf-fuer-6-bis-8-jaehrige',
                ],
                'aufgaben-app-fuer-teenager' => [
                    'aufgaben-app-fuer-kinder-auswaehlen',
                    'routine-app-fuer-kinder-auswaehlen',
                    'tagesablauf-fuer-10-bis-13-jaehrige',
                ],
                'aufgaben-app-fuer-kinder-auswaehlen' => [
                    'aufgaben-app-fuer-teenager',
                    'joon-busykid-homey-alternativen-fuer-familien',
                    'punktesystem-fuer-kinder',
                ],
                'tagesablauf-fuer-4-bis-5-jaehrige' => [
                    'tagesablauf-fuer-kinder-nach-alter',
                    'schlafenszeit-kinder-tabelle-nach-alter',
                    'tagesablauf-fuer-6-bis-8-jaehrige',
                ],
                'neujahrsvorsaetze-fuer-kinder-beispiele-nach-alter' => [
                    'smart-ziele-fuer-kinder-beispiele',
                    'weihnachtliche-familienziele-sinnvolle-feiertage-mit-kindern',
                    'ziele-fuer-mein-kind-im-schuljahr',
                ],
                'weihnachtsferien-tagesablauf-fuer-kinder' => [
                    'schlafenszeit-kinder-tabelle-nach-alter',
                    'weihnachtsgeschenke-fuer-kinder-nach-alter',
                    'weihnachtliche-familienziele-sinnvolle-feiertage-mit-kindern',
                ],
                'weihnachtliche-familienziele-sinnvolle-feiertage-mit-kindern' => [
                    'weihnachtsgeschenke-fuer-kinder-nach-alter',
                    'weihnachtsferien-tagesablauf-fuer-kinder',
                    'neujahrsvorsaetze-fuer-kinder-beispiele-nach-alter',
                ],
                'weihnachtsgeschenke-fuer-kinder-nach-alter' => [
                    'belohnungsideen-fuer-kinder-nach-alter',
                    'weihnachtliche-familienziele-sinnvolle-feiertage-mit-kindern',
                    'weihnachtsferien-tagesablauf-fuer-kinder',
                ],
                'belohnungsideen-fuer-kinder-nach-alter' => [
                    'punktesystem-fuer-kinder',
                    'belohnungen-fuer-kinder-ohne-geld',
                    'weihnachtsgeschenke-fuer-kinder-nach-alter',
                ],
                'belohnungen-fuer-kinder-ohne-geld' => [
                    'belohnungsideen-fuer-kinder-nach-alter',
                    'punktesystem-fuer-kinder',
                    'belohnungstafel-fuer-kinder',
                ],
                'morgenroutine-fuer-10-bis-13-jaehrige' => [
                    'tagesablauf-fuer-10-bis-13-jaehrige',
                    'schlafenszeit-kinder-tabelle-nach-alter',
                    'morgenroutine-fuer-kinder-schritt-fuer-schritt',
                ],
                'routine-app-fuer-kinder-auswaehlen' => [
                    'aufgaben-app-fuer-teenager',
                    'aufgaben-app-fuer-kinder-auswaehlen',
                    'tagesablauf-fuer-kinder-nach-alter',
                ],
                'ziele-fuer-mein-kind-im-schuljahr' => [
                    'smart-ziele-fuer-kinder-beispiele',
                    'ziele-setzen-fuer-kinder-smart-methode',
                    'kind-auf-das-neue-schuljahr-vorbereiten',
                ],
                'belohnungstafel-fuer-kinder' => [
                    'punktesystem-fuer-kinder',
                    'belohnungen-fuer-kinder-ohne-geld',
                    'altersgerechte-aufgaben-fuer-kinder',
                ],
                'punktesystem-fuer-kinder' => [
                    'belohnungstafel-fuer-kinder',
                    'belohnungsideen-fuer-kinder-nach-alter',
                    'kinder-fuer-hausarbeit-belohnen-pro-und-contra',
                ],
                'kindern-sparen-beibringen' => [
                    'taschengeld-fuer-kinder-ab-wann-und-wie-viel',
                    'familienbudget-kinder-in-die-finanzplanung-einbeziehen',
                    'punktesystem-fuer-kinder',
                ],
                'aufgaben-unter-geschwistern-aufteilen' => [
                    'altersgerechte-aufgaben-fuer-kinder',
                    'punktesystem-fuer-kinder',
                    'kinder-motivieren-im-haushalt-zu-helfen-ohne-zu-nerven',
                ],
                'familienkonferenz-mit-kindern' => [
                    'tagesablauf-fuer-kinder-nach-alter',
                    'familienziele-setzen-die-kinder-wirklich-einhalten',
                    'aufgaben-unter-geschwistern-aufteilen',
                ],
                'kinder-motivieren-im-haushalt-zu-helfen-ohne-zu-nerven' => [
                    'altersgerechte-aufgaben-fuer-kinder',
                    'kinder-fuer-hausarbeit-belohnen-pro-und-contra',
                    'morgenroutine-fuer-kinder-schritt-fuer-schritt',
                ],
                'kinder-zum-aufraumen-motivieren-8-tipps' => [
                    'altersgerechte-aufgaben-fuer-kinder',
                    'kinder-fuer-hausarbeit-belohnen-pro-und-contra',
                    'kinder-motivieren-im-haushalt-zu-helfen-ohne-zu-nerven',
                ],
                'altersgerechte-aufgaben-fuer-kinder' => [
                    'kinder-zum-aufraumen-motivieren-8-tipps',
                    'kinder-motivieren-im-haushalt-zu-helfen-ohne-zu-nerven',
                    'kinder-fuer-hausarbeit-belohnen-pro-und-contra',
                ],
                'kinder-fuer-hausarbeit-belohnen-pro-und-contra' => [
                    'punktesystem-fuer-kinder',
                    'belohnungstafel-fuer-kinder',
                    'taschengeld-fuer-kinder-ab-wann-und-wie-viel',
                ],
                'morgenroutine-fuer-kinder-schritt-fuer-schritt' => [
                    'tagesablauf-fuer-kinder-nach-alter',
                    'morgenroutine-fuer-10-bis-13-jaehrige',
                    'abendroutine-fuer-kinder-stressfrei-den-tag-beenden',
                ],
                'abendroutine-fuer-kinder-stressfrei-den-tag-beenden' => [
                    'schlafenszeit-kinder-tabelle-nach-alter',
                    'tagesablauf-fuer-kinder-nach-alter',
                    'morgenroutine-fuer-kinder-schritt-fuer-schritt',
                ],
                'kindern-helfen-gute-gewohnheiten-aufzubauen' => [
                    'tagesablauf-fuer-kinder-nach-alter',
                    'morgenroutine-fuer-kinder-schritt-fuer-schritt',
                    'abendroutine-fuer-kinder-stressfrei-den-tag-beenden',
                ],
                'bildschirmzeit-fuer-kinder-wie-viel-und-wie' => [
                    'bildschirmzeit-kinder-was-experten-sagen',
                    'kindersicherheit-im-internet-was-eltern-wissen-muessen',
                    'kindern-helfen-gute-gewohnheiten-aufzubauen',
                ],
                'bildschirmzeit-kinder-was-experten-sagen' => [
                    'bildschirmzeit-fuer-kinder-wie-viel-und-wie',
                    'kindersicherheit-im-internet-was-eltern-wissen-muessen',
                    'kindern-helfen-gute-gewohnheiten-aufzubauen',
                ],
                'kindersicherheit-im-internet-was-eltern-wissen-muessen' => [
                    'bildschirmzeit-fuer-kinder-wie-viel-und-wie',
                    'bildschirmzeit-kinder-was-experten-sagen',
                    'kinderemotionen-wie-man-ueber-gefuehle-spricht',
                ],
                'taschengeld-fuer-kinder-ab-wann-und-wie-viel' => [
                    'kindern-sparen-beibringen',
                    'familienbudget-kinder-in-die-finanzplanung-einbeziehen',
                    'kinder-fuer-hausarbeit-belohnen-pro-und-contra',
                ],
                'familienbudget-kinder-in-die-finanzplanung-einbeziehen' => [
                    'taschengeld-fuer-kinder-ab-wann-und-wie-viel',
                    'kinder-fuer-hausarbeit-belohnen-pro-und-contra',
                    'selbststaendigkeit-bei-kindern-foerdern-praktische-tipps',
                ],
                'selbststaendigkeit-bei-kindern-foerdern-praktische-tipps' => [
                    'was-kinder-in-welchem-alter-allein-koennen',
                    'altersgerechte-aufgaben-fuer-kinder',
                    'kindern-helfen-gute-gewohnheiten-aufzubauen',
                ],
                'kind-auf-die-schule-vorbereiten-kompletter-ratgeber' => [
                    'kind-auf-das-neue-schuljahr-vorbereiten',
                    'lernmotivation-bei-kindern-was-tun-wenn-sie-nicht-wollen',
                    'morgenroutine-fuer-kinder-schritt-fuer-schritt',
                ],
                'kind-auf-das-neue-schuljahr-vorbereiten' => [
                    'kind-auf-die-schule-vorbereiten-kompletter-ratgeber',
                    'lernmotivation-bei-kindern-was-tun-wenn-sie-nicht-wollen',
                    'morgenroutine-fuer-kinder-schritt-fuer-schritt',
                ],
                'lernmotivation-bei-kindern-was-tun-wenn-sie-nicht-wollen' => [
                    'selbststaendig-lernen-hausaufgaben-routine',
                    'kindern-helfen-gute-gewohnheiten-aufzubauen',
                    'kind-auf-die-schule-vorbereiten-kompletter-ratgeber',
                ],
                'kinderemotionen-wie-man-ueber-gefuehle-spricht' => [
                    'wutanfaelle-bei-kindern-richtig-reagieren',
                    'positive-erziehung-disziplin-ohne-strafen',
                    'kindern-helfen-gute-gewohnheiten-aufzubauen',
                ],
                'positive-erziehung-disziplin-ohne-strafen' => [
                    'kinderemotionen-wie-man-ueber-gefuehle-spricht',
                    'wutanfaelle-bei-kindern-richtig-reagieren',
                    'kindern-helfen-gute-gewohnheiten-aufzubauen',
                ],
            ],
        ];

        return $clusters[$locale][$slug] ?? [];
    }

    private function getArticleIndexPriority(string $locale): array
    {
        return [
            'lt' => [
                'motyvacine-lentele-vaikams',
                'kaledines-dovanos-vaikams-pagal-amziu',
                'vaiku-dienos-rutina-pagal-amziu',
                'dienotvarke-6-8-metu-vaikui',
                'dienotvarke-10-13-metu-vaikui',
                'rutina-po-pamoku-vaikams',
                'vaiko-tikslai-mokslo-metams-pagal-klase',
                'kada-vaikas-turi-eiti-miegoti-pagal-amziu',
                'dienotvarke-4-5-metu-vaikui',
                'ka-vaikas-gali-daryti-pats-pagal-amziu',
                'kaip-ismokyti-vaika-mokytis-savarankiskai',
                'pareigu-programele-paaugliams',
                'nauju-metu-tikslai-vaikams-pavyzdziai-pagal-amziu',
                'ziemos-atostogu-dienotvarke-vaikams',
                'apdovanojimu-idejos-vaikams-pagal-amziu',
                'ryto-rutina-10-13-metu-vaikui',
                'rutinos-programele-vaikams-kaip-issirinkti',
                'tasku-sistema-vaikams',
                'kaip-ismokyti-vaika-taupyti',
                'pareigu-paskirstymas-keliems-vaikams',
                'seimos-susirinkimas-savaites-planui',
                'namu-ruosos-darbai-pagal-vaiko-amziu',
                'kaip-motyvuoti-vaika-atlikti-namu-ruosos-darbus',
                'kaip-motyvuoti-vaikus-atlikti-namu-darbus-be-nuolatinio-priminejimo',
                'kaip-kelti-tikslus-vaikams-smart-metodas',
                'smart-tikslu-vaikams-pavyzdziai',
                'tikslu-kelimo-veiklos-vaikams',
                'smart-tikslu-darbo-lapas-vaikams',
                'kaip-kelti-seimos-tikslus-kuriu-vaikai-is-tiesu-laikosi',
                'ryto-rutina-vaikams-zingsnis-po-zingsnio',
                'vakaro-rutina-vaikams-kaip-uzbaigti-diena-be-streso',
                'ar-verta-atlyginti-vaikams-uz-namu-darbus',
                'kaip-padeti-vaikui-susikurti-gerus-iprocius',
                'kisenpinigiai-vaikams-nuo-keliu-metu-pradeti',
                'vaiko-savarankiskumo-ugdymas-praktiniai-patarimai',
                'ekranu-laikas-vaikams-kiek-ir-kaip',
            ],
            'en' => [
                'reward-chart-for-kids-that-works',
                'christmas-gifts-for-kids-by-age',
                'daily-routine-for-kids-by-age',
                'daily-schedule-for-6-to-8-year-olds',
                'daily-routine-for-10-to-13-year-olds',
                'after-school-routine-for-kids',
                'goals-for-my-child-this-school-year',
                'bedtime-by-age-chart-for-kids',
                'daily-schedule-for-4-and-5-year-olds',
                'what-kids-can-do-on-their-own-by-age',
                'how-to-teach-a-child-to-study-independently',
                'chore-app-for-tweens-and-teens',
                'new-years-goals-for-kids-examples-by-age',
                'winter-break-schedule-for-kids',
                'reward-ideas-for-kids-by-age',
                'morning-routine-for-10-to-13-year-olds',
                'routine-app-for-kids-how-to-choose',
                'point-system-for-kids',
                'how-to-teach-kids-to-save-money',
                'how-to-divide-chores-between-siblings',
                'family-meeting-agenda-for-kids',
                'age-appropriate-chores-for-kids',
                'how-to-motivate-kids-to-do-chores',
                'how-to-motivate-kids-to-do-chores-without-nagging',
                'how-to-set-goals-for-kids-smart-method',
                'smart-goals-for-kids-examples',
                'goal-setting-activities-for-kids',
                'goal-setting-worksheet-for-kids',
                'how-to-set-family-goals-that-kids-actually-follow',
                'morning-routine-for-kids-step-by-step',
                'evening-routine-for-kids-how-to-end-the-day-without-stress',
                'should-you-reward-kids-for-chores',
                'how-to-help-kids-build-good-habits',
                'allowance-for-kids-when-to-start',
                'building-child-independence-practical-tips',
                'screen-time-for-kids-how-much-and-how',
            ],
            'de' => [
                'weihnachtsgeschenke-fuer-kinder-nach-alter',
                'tagesablauf-fuer-kinder-nach-alter',
                'tagesablauf-fuer-6-bis-8-jaehrige',
                'tagesablauf-fuer-10-bis-13-jaehrige',
                'nachmittagsroutine-nach-der-schule',
                'ziele-fuer-mein-kind-im-schuljahr',
                'schlafenszeit-kinder-tabelle-nach-alter',
                'tagesablauf-fuer-4-bis-5-jaehrige',
                'was-kinder-in-welchem-alter-allein-koennen',
                'selbststaendig-lernen-hausaufgaben-routine',
                'aufgaben-app-fuer-teenager',
                'neujahrsvorsaetze-fuer-kinder-beispiele-nach-alter',
                'weihnachtsferien-tagesablauf-fuer-kinder',
                'belohnungsideen-fuer-kinder-nach-alter',
                'morgenroutine-fuer-10-bis-13-jaehrige',
                'routine-app-fuer-kinder-auswaehlen',
                'belohnungstafel-fuer-kinder',
                'punktesystem-fuer-kinder',
                'altersgerechte-aufgaben-fuer-kinder',
                'ziele-setzen-fuer-kinder-smart-methode',
                'smart-ziele-fuer-kinder-beispiele',
                'ziele-setzen-mit-kindern-uebungen',
                'smart-ziele-arbeitsblatt-fuer-kinder',
                'kindern-sparen-beibringen',
                'aufgaben-unter-geschwistern-aufteilen',
                'familienkonferenz-mit-kindern',
                'kinder-zum-aufraumen-motivieren-8-tipps',
                'kinder-motivieren-im-haushalt-zu-helfen-ohne-zu-nerven',
                'familienziele-setzen-die-kinder-wirklich-einhalten',
                'morgenroutine-fuer-kinder-schritt-fuer-schritt',
                'abendroutine-fuer-kinder-stressfrei-den-tag-beenden',
                'kinder-fuer-hausarbeit-belohnen-pro-und-contra',
                'kindern-helfen-gute-gewohnheiten-aufzubauen',
                'taschengeld-fuer-kinder-ab-wann-und-wie-viel',
                'selbststaendigkeit-bei-kindern-foerdern-praktische-tipps',
                'bildschirmzeit-fuer-kinder-wie-viel-und-wie',
            ],
        ][$locale] ?? [];
    }

    private function getCategoryNavigation(string $locale): array
    {
        return collect($this->categorySlugMap($locale))
            ->map(fn (string $slug, string $category) => [
                'key' => $category,
                'slug' => $slug,
                'url' => $this->categoryUrl($locale, $category),
            ])
            ->values()
            ->all();
    }

    private function categoryFromSlug(string $slug, string $locale): ?string
    {
        return array_flip($this->categorySlugMap($locale))[$slug] ?? null;
    }

    private function categoryUrl(string $locale, string $category): string
    {
        $baseUrl = rtrim(config('app.url'), '/');
        $slug = $this->categorySlugMap($locale)[$category] ?? $category;

        return match ($locale) {
            'lt' => "{$baseUrl}/lt/straipsniai/kategorija/{$slug}",
            'de' => "{$baseUrl}/de/artikel/kategorie/{$slug}",
            default => "{$baseUrl}/learn/category/{$slug}",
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

    private function getCategorySeo(string $category, string $locale): array
    {
        $copy = [
            'lt' => [
                'chores' => [
                    'heading' => 'Straipsniai apie vaikų pareigas',
                    'lead' => 'Praktiniai gidai apie namų darbus, pareigas pagal amžių ir vaikų motyvaciją padėti namuose.',
                    'metaTitle' => 'Straipsniai apie vaikų pareigas ir namų darbus | Hold My Lemonade',
                    'metaDescription' => 'Gidai tėvams apie vaikų pareigas, namų ruošos darbus, motyvaciją ir atsakomybės ugdymą šeimoje.',
                ],
                'routines' => [
                    'heading' => 'Straipsniai apie vaikų rutinas',
                    'lead' => 'Ryto, vakaro ir kasdienės rutinos, kurios padeda vaikams jaustis ramiau ir veikti savarankiškiau.',
                    'metaTitle' => 'Vaikų rutinos: ryto ir vakaro gidai | Hold My Lemonade',
                    'metaDescription' => 'Patarimai tėvams apie vaikų ryto rutiną, vakaro rutiną ir kasdienius įpročius be nuolatinių priminimų.',
                ],
                'rewards' => [
                    'heading' => 'Straipsniai apie apdovanojimus vaikams',
                    'lead' => 'Kaip naudoti apdovanojimus, Lemo taškus ir motyvaciją taip, kad tai padėtų, o ne virstų papirkinėjimu.',
                    'metaTitle' => 'Apdovanojimai vaikams ir motyvacija | Hold My Lemonade',
                    'metaDescription' => 'Straipsniai apie vaikų apdovanojimus, atlygius už pareigas ir motyvacijos sistemas šeimoje.',
                ],
                'habits' => [
                    'heading' => 'Straipsniai apie vaikų įpročius',
                    'lead' => 'Kaip padėti vaikui kurti gerus įpročius, matyti progresą ir išlaikyti nuoseklumą.',
                    'metaTitle' => 'Vaikų įpročiai ir nuoseklumas | Hold My Lemonade',
                    'metaDescription' => 'Praktiniai straipsniai apie vaikų įpročių formavimą, emocijas, pozityvų auklėjimą ir kasdienį progresą.',
                ],
                'screen-time' => [
                    'heading' => 'Straipsniai apie vaikų ekranų laiką',
                    'lead' => 'Aiškios taisyklės, saugumas internete ir ramesni susitarimai dėl ekranų šeimoje.',
                    'metaTitle' => 'Vaikų ekranų laikas ir saugumas internete | Hold My Lemonade',
                    'metaDescription' => 'Gidai tėvams apie vaikų ekranų laiką, specialistų rekomendacijas ir saugumą internete.',
                ],
                'finances' => [
                    'heading' => 'Straipsniai apie vaikų finansinį ugdymą',
                    'lead' => 'Kišenpinigiai, taupymas, šeimos biudžetas ir pirmieji praktiniai pinigų valdymo įgūdžiai.',
                    'metaTitle' => 'Vaikų finansinis ugdymas ir kišenpinigiai | Hold My Lemonade',
                    'metaDescription' => 'Patarimai apie kišenpinigius vaikams, šeimos biudžetą, taupymą ir finansinio raštingumo ugdymą.',
                ],
                'independence' => [
                    'heading' => 'Straipsniai apie vaiko savarankiškumą',
                    'lead' => 'Kaip duoti vaikui daugiau atsakomybės, aiškumo ir pasitikėjimo kasdienėse situacijose.',
                    'metaTitle' => 'Vaiko savarankiškumo ugdymas | Hold My Lemonade',
                    'metaDescription' => 'Straipsniai apie vaikų savarankiškumą, atsakomybę, tikslus ir praktinius įgūdžius šeimoje.',
                ],
                'school' => [
                    'heading' => 'Straipsniai apie mokyklos įpročius',
                    'lead' => 'Pasiruošimas mokyklai, mokymosi motyvacija, namų darbai ir ramesnis mokyklinis ritmas.',
                    'metaTitle' => 'Mokyklos įpročiai ir vaikų motyvacija mokytis | Hold My Lemonade',
                    'metaDescription' => 'Gidai apie vaikų pasiruošimą mokyklai, mokymosi motyvaciją, namų darbus ir gerus mokyklos įpročius.',
                ],
                'motivation' => [
                    'heading' => 'Straipsniai apie vaikų motyvaciją',
                    'lead' => 'Kodėl vaikai atidėlioja, kaip motyvuoti be spaudimo ir kaip paversti tikslus aiškiais žingsniais.',
                    'metaTitle' => 'Vaikų motyvacija: praktiniai gidai tėvams | Hold My Lemonade',
                    'metaDescription' => 'Straipsniai apie vaikų motyvaciją, SMART tikslus, mokymąsi, pareigas ir pozityvų auklėjimą.',
                ],
            ],
            'en' => [
                'chores' => [
                    'heading' => 'Articles about chores for kids',
                    'lead' => 'Practical guides on chore charts, age-appropriate chores, and motivating kids without constant nagging.',
                    'metaTitle' => 'Chores for Kids: Guides for Parents | Hold My Lemonade',
                    'metaDescription' => 'Parent guides about chores for kids, chore charts, motivation, rewards, and building responsibility at home.',
                ],
                'routines' => [
                    'heading' => 'Articles about routines for kids',
                    'lead' => 'Morning, evening, and daily routines that help children feel calmer and more independent.',
                    'metaTitle' => 'Routines for Kids: Morning and Evening Guides | Hold My Lemonade',
                    'metaDescription' => 'Guides for parents about morning routines, evening routines, and daily structure for children.',
                ],
                'rewards' => [
                    'heading' => 'Articles about rewards for kids',
                    'lead' => 'How to use rewards and Lemo points in a way that supports motivation without turning everything into a transaction.',
                    'metaTitle' => 'Rewards for Kids and Motivation Systems | Hold My Lemonade',
                    'metaDescription' => 'Articles about rewards for kids, chore rewards, family motivation systems, and positive reinforcement.',
                ],
                'habits' => [
                    'heading' => 'Articles about habits for kids',
                    'lead' => 'Help children build good habits, see progress, and stay consistent one small step at a time.',
                    'metaTitle' => 'Habits for Kids: Practical Parent Guides | Hold My Lemonade',
                    'metaDescription' => 'Practical guides about building good habits for kids, emotional skills, consistency, and daily progress.',
                ],
                'screen-time' => [
                    'heading' => 'Articles about screen time for kids',
                    'lead' => 'Clear rules, online safety, and calmer family conversations about screens.',
                    'metaTitle' => 'Screen Time for Kids and Online Safety | Hold My Lemonade',
                    'metaDescription' => 'Parent guides about screen time for kids, online safety, expert recommendations, and healthy digital habits.',
                ],
                'finances' => [
                    'heading' => 'Articles about money skills for kids',
                    'lead' => 'Allowance, saving, family budgeting, and practical first steps toward financial literacy.',
                    'metaTitle' => 'Money Skills for Kids: Allowance and Saving | Hold My Lemonade',
                    'metaDescription' => 'Guides about allowance for kids, saving, family budgeting, and teaching children practical money skills.',
                ],
                'independence' => [
                    'heading' => 'Articles about child independence',
                    'lead' => 'How to give children more responsibility, clarity, and confidence in daily life.',
                    'metaTitle' => 'Building Child Independence: Parent Guides | Hold My Lemonade',
                    'metaDescription' => 'Articles about building child independence, responsibility, goal-setting, and practical family routines.',
                ],
                'school' => [
                    'heading' => 'Articles about school habits',
                    'lead' => 'School prep, homework, motivation to study, and calmer routines around learning.',
                    'metaTitle' => 'School Habits for Kids and Study Motivation | Hold My Lemonade',
                    'metaDescription' => 'Guides about school habits for kids, homework routines, study motivation, and preparing children for school.',
                ],
                'motivation' => [
                    'heading' => 'Articles about motivation for kids',
                    'lead' => 'Why kids procrastinate, how to motivate without pressure, and how to turn goals into clear steps.',
                    'metaTitle' => 'Motivation for Kids: Practical Parent Guides | Hold My Lemonade',
                    'metaDescription' => 'Articles about motivation for kids, SMART goals, chores, learning, and positive parenting.',
                ],
            ],
            'de' => [
                'chores' => [
                    'heading' => 'Artikel über Aufgaben für Kinder',
                    'lead' => 'Praktische Ratgeber zu Aufgabentafeln, altersgerechten Aufgaben und Motivation ohne ständiges Erinnern.',
                    'metaTitle' => 'Aufgaben für Kinder: Ratgeber für Eltern | Hold My Lemonade',
                    'metaDescription' => 'Ratgeber über Aufgaben für Kinder, Aufgabentafeln, Motivation, Belohnungen und Verantwortung im Familienalltag.',
                ],
                'routines' => [
                    'heading' => 'Artikel über Routinen für Kinder',
                    'lead' => 'Morgen-, Abend- und Alltagsroutinen, die Kindern mehr Ruhe und Selbstständigkeit geben.',
                    'metaTitle' => 'Routinen für Kinder: Morgen und Abend | Hold My Lemonade',
                    'metaDescription' => 'Ratgeber für Eltern über Morgenroutine, Abendroutine und klare Tagesstruktur für Kinder.',
                ],
                'rewards' => [
                    'heading' => 'Artikel über Belohnungen für Kinder',
                    'lead' => 'Wie Belohnungen und Lemo-Punkte motivieren können, ohne dass alles zum Handel wird.',
                    'metaTitle' => 'Belohnungen für Kinder und Motivation | Hold My Lemonade',
                    'metaDescription' => 'Artikel über Belohnungen für Kinder, Aufgaben, Motivation und positive Verstärkung in der Familie.',
                ],
                'habits' => [
                    'heading' => 'Artikel über Gewohnheiten für Kinder',
                    'lead' => 'Wie Kinder gute Gewohnheiten aufbauen, Fortschritt sehen und langfristig dranbleiben.',
                    'metaTitle' => 'Gewohnheiten für Kinder aufbauen | Hold My Lemonade',
                    'metaDescription' => 'Praktische Artikel über gute Gewohnheiten bei Kindern, Emotionen, positive Erziehung und tägliche Fortschritte.',
                ],
                'screen-time' => [
                    'heading' => 'Artikel über Bildschirmzeit für Kinder',
                    'lead' => 'Klare Regeln, Online-Sicherheit und ruhigere Gespräche über digitale Medien.',
                    'metaTitle' => 'Bildschirmzeit für Kinder und Online-Sicherheit | Hold My Lemonade',
                    'metaDescription' => 'Ratgeber über Bildschirmzeit für Kinder, Online-Sicherheit, Empfehlungen und gesunde digitale Gewohnheiten.',
                ],
                'finances' => [
                    'heading' => 'Artikel über Geldkompetenz für Kinder',
                    'lead' => 'Taschengeld, Sparen, Familienbudget und erste praktische Schritte im Umgang mit Geld.',
                    'metaTitle' => 'Geldkompetenz für Kinder: Taschengeld und Sparen | Hold My Lemonade',
                    'metaDescription' => 'Ratgeber über Taschengeld für Kinder, Sparen, Familienbudget und finanzielle Bildung im Alltag.',
                ],
                'independence' => [
                    'heading' => 'Artikel über Selbstständigkeit bei Kindern',
                    'lead' => 'Wie Kinder mehr Verantwortung, Klarheit und Vertrauen im Alltag entwickeln.',
                    'metaTitle' => 'Selbstständigkeit bei Kindern fördern | Hold My Lemonade',
                    'metaDescription' => 'Artikel über Selbstständigkeit, Verantwortung, Zielsetzung und praktische Routinen für Kinder.',
                ],
                'school' => [
                    'heading' => 'Artikel über Schulgewohnheiten',
                    'lead' => 'Schulvorbereitung, Hausaufgaben, Lernmotivation und ruhigere Routinen rund ums Lernen.',
                    'metaTitle' => 'Schulgewohnheiten und Lernmotivation für Kinder | Hold My Lemonade',
                    'metaDescription' => 'Ratgeber über Schulgewohnheiten, Hausaufgaben, Lernmotivation und Vorbereitung auf die Schule.',
                ],
                'motivation' => [
                    'heading' => 'Artikel über Motivation bei Kindern',
                    'lead' => 'Warum Kinder aufschieben, wie Motivation ohne Druck funktioniert und wie Ziele klarer werden.',
                    'metaTitle' => 'Motivation bei Kindern: Ratgeber für Eltern | Hold My Lemonade',
                    'metaDescription' => 'Artikel über Motivation bei Kindern, SMART-Ziele, Aufgaben, Lernen und positive Erziehung.',
                ],
            ],
        ];

        return $copy[$locale][$category] ?? $copy['en'][$category] ?? [];
    }

    private function buildIndexAlternates(): array
    {
        return [
            'en' => Article::indexUrl('en'),
            'lt' => Article::indexUrl('lt'),
            'de' => Article::indexUrl('de'),
            'x-default' => Article::indexUrl('en'),
        ];
    }

    private function buildCategoryAlternates(string $category): array
    {
        return [
            'en' => $this->categoryUrl('en', $category),
            'lt' => $this->categoryUrl('lt', $category),
            'de' => $this->categoryUrl('de', $category),
            'x-default' => $this->categoryUrl('en', $category),
        ];
    }

    private function buildShowAlternates(Article $article): array
    {
        $alternates = ['x-default' => $article->getUrl('en')];

        foreach ($article->availableLocales() as $locale) {
            $url = $article->getUrl($locale);
            if ($url) {
                $alternates[$locale] = $url;
            }
        }

        return $alternates;
    }
}
