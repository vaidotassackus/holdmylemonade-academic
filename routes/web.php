<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AiVisibilityLandingController;
use App\Http\Controllers\Api\StreakController;
use App\Http\Controllers\Api\V1\AwardRedemptionsController;
use App\Http\Controllers\Api\V1\AwardsController;
// UI
use App\Http\Controllers\Api\V1\AwardSuggestionsController;
use App\Http\Controllers\Api\V1\DeviceTokensController;
use App\Http\Controllers\Api\V1\GoalReflectionsController;
use App\Http\Controllers\Api\V1\GoalsController;
use App\Http\Controllers\Api\V1\GoalTemplateController;
use App\Http\Controllers\AppReviewPromptController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\AwardTemplateController;
use App\Http\Controllers\ChildUserController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardPremiumOfferController;
use App\Http\Controllers\DashboardProductMomentController;
// API (web session)
use App\Http\Controllers\DashboardSummaryController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\ExtensionConnectController;
use App\Http\Controllers\FamilyAdultsController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\FamilyGrowthReportController;
use App\Http\Controllers\GoalPraiseController;
use App\Http\Controllers\MetaCampaignLandingController;
use App\Http\Controllers\MobileAppPromoController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfileController;
// Settings
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SettingsPasskeyController;
use App\Http\Controllers\StarterPackController;
use App\Http\Controllers\StaticPageController;
// Family
use App\Http\Controllers\SwitchAccountController;
use App\Http\Controllers\Ui\AiPlannerPageController;
use App\Http\Controllers\Ui\AnalyticsEventController;
use App\Http\Controllers\Ui\ChallengesPageController;
use App\Http\Controllers\Ui\GoalHistoryPageController;
// Contact
use App\Http\Controllers\Ui\GoalsKidsPageController;
// Articles
use App\Http\Controllers\Ui\GoalsParentPageController;
// Account Switching
use App\Http\Controllers\Ui\InsightsPageController;
use App\Http\Controllers\Ui\InsightStateController;
// Activity Feed
use App\Http\Controllers\UnsubscribeController;
use App\Http\Middleware\EnsureOnboardingCompleted;
use App\Http\Middleware\KidOnly;
use App\Http\Middleware\ParentOnly;
use App\Http\Middleware\UnderConstruction;
use App\Services\FamilyStartProgressService;
use App\Support\SeoTranslations;
// Middleware
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
// Demo
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Universal Links / App Links (.well-known)
|--------------------------------------------------------------------------
| These files enable deep linking from emails and web to the native app.
| iOS: apple-app-site-association
| Android: assetlinks.json
*/
Route::get('.well-known/apple-app-site-association', function () {
    return response()->file(
        public_path('.well-known/apple-app-site-association'),
        ['Content-Type' => 'application/json']
    );
});

Route::get('.well-known/assetlinks.json', function () {
    return response()->file(
        public_path('.well-known/assetlinks.json'),
        ['Content-Type' => 'application/json']
    );
});

// Session cookies for web/native WebView; bearer tokens for API clients.
Route::get('/family-media/{kind}/{filename}', \App\Http\Controllers\PrivateMediaController::class)
    ->where('kind', 'avatars|evidence')
    ->where('filename', '[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp|mp4)')
    ->middleware(\App\Http\Middleware\AuthenticatePrivateMedia::class)
    ->name('family-media.show');

// Defense in depth for PHP development servers; Nginx must block these too.
Route::get('/storage/{kind}/{path?}', fn () => abort(404))
    ->where('kind', 'avatars|evidence')->where('path', '.*');

Route::get('/llms.txt', function () {
    return response(
        file_get_contents(public_path('llms.txt')),
        200,
        ['Content-Type' => 'text/plain; charset=UTF-8']
    );
})->name('llms');

Route::get('/admin/growth', FamilyGrowthReportController::class)
    ->middleware('throttle:30,1')
    ->name('admin.growth');

Route::get('/billing/confirmed-purchase', \App\Http\Controllers\ConfirmedPurchaseController::class)
    ->middleware(['auth', 'throttle:30,1'])
    ->name('billing.confirmed-purchase');

// One-click answer from the re-engagement email. Works without signing in.
Route::get('/feedback/inactivity/{user}/{reason}', [\App\Http\Controllers\InactivityReasonController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('feedback.inactivity.show');
Route::post('/feedback/inactivity', [\App\Http\Controllers\InactivityReasonController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('feedback.inactivity.store');

Route::get('/llms-full.txt', function () {
    return response(
        file_get_contents(public_path('llms-full.txt')),
        200,
        ['Content-Type' => 'text/plain; charset=UTF-8']
    );
})->name('llms.full');

/*
|--------------------------------------------------------------------------
| Public landing page (localized)
|--------------------------------------------------------------------------
*/
$homepageHandler = function (string $locale) {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    // SetLocale leaves "/" to the session or browser language, but this page is
    // always rendered in $locale, so <html lang> and the preloaded translations
    // must follow it. The visitor's saved language stays as it is.
    app()->setLocale($locale);

    $baseUrl = rtrim(config('app.url'), '/');

    $canonicalMap = [
        'en' => $baseUrl.'/',
        'lt' => $baseUrl.'/lt',
        'de' => $baseUrl.'/de',
    ];

    return Inertia::render('Welcome', [
        'appName' => config('app.name', 'Hold My Lemonade'),
        'isAuthenticated' => false,
        'user' => null,
        'locale' => $locale,
        'seo' => [
            'locale' => $locale,
            'pageKey' => 'home',
            ...SeoTranslations::meta('home', $locale),
            'alternates' => [
                'en' => $baseUrl.'/',
                'lt' => $baseUrl.'/lt',
                'de' => $baseUrl.'/de',
                'x-default' => $baseUrl.'/',
            ],
            'canonical' => $canonicalMap[$locale] ?? $baseUrl.'/',
        ],
    ]);
};

Route::get('/', fn () => $homepageHandler('en'))->name('home');
Route::get('/lt', fn () => $homepageHandler('lt'))->name('home.lt');
Route::get('/de', fn () => $homepageHandler('de'))->name('home.de');

Route::get('/meta/{slug}', fn (Request $request, string $slug) => app(MetaCampaignLandingController::class)->show($request, 'en', $slug))
    ->name('meta-campaign.show');
Route::get('/lt/meta/{slug}', fn (Request $request, string $slug) => app(MetaCampaignLandingController::class)->show($request, 'lt', $slug))
    ->name('meta-campaign.show.lt');
Route::get('/de/meta/{slug}', fn (Request $request, string $slug) => app(MetaCampaignLandingController::class)->show($request, 'de', $slug))
    ->name('meta-campaign.show.de');

/*
|--------------------------------------------------------------------------
| Demo Mode
|--------------------------------------------------------------------------
| Allow visitors to explore the app without registering.
*/
Route::get('/demo/start/{role?}', [DemoController::class, 'start'])
    ->where('role', 'kid|parent')
    ->name('demo.start');
Route::get('/demo/exit', [DemoController::class, 'exit'])->name('demo.exit');

// „Under construction“: registruojame tik ne production
if (! app()->environment('production')) {
    Route::get('/under-construction', fn () => Inertia::render('UnderConstruction'))
        ->name('under.construction');
}

/*
|--------------------------------------------------------------------------
| Static pages (localized URLs)
|--------------------------------------------------------------------------
*/

// Register all static pages from config
foreach (config('static-pages.pages') as $pageKey => $localeConfigs) {
    // EN routes (no prefix)
    $enSlug = $localeConfigs['en']['slug'];
    Route::get($enSlug, fn () => app(StaticPageController::class)->show($pageKey, 'en'))
        ->name("static.{$pageKey}");

    // LT routes (with /lt prefix)
    $ltSlug = $localeConfigs['lt']['slug'];
    Route::get("lt/{$ltSlug}", fn () => app(StaticPageController::class)->show($pageKey, 'lt'))
        ->name("static.{$pageKey}.lt");

    // DE routes (with /de prefix)
    $deSlug = $localeConfigs['de']['slug'];
    Route::get("de/{$deSlug}", fn () => app(StaticPageController::class)->show($pageKey, 'de'))
        ->name("static.{$pageKey}.de");
}

// Contact form POST (all locales)
Route::middleware('throttle:contact')->group(function () {
    Route::post('/contact', [ContactController::class, 'store'])->name('contact.submit');
    Route::post('/lt/kontaktai', [ContactController::class, 'store'])->name('contact.submit.lt');
    Route::post('/de/kontakt', [ContactController::class, 'store'])->name('contact.submit.de');
});

/*
|--------------------------------------------------------------------------
| Articles / Learn section (localized)
|--------------------------------------------------------------------------
*/
Route::get('learn', fn () => app(ArticleController::class)->index('en'))->name('articles.index');
Route::get('learn/category/{categorySlug}', fn (string $categorySlug) => app(ArticleController::class)->category($categorySlug, 'en'))->name('articles.category');
Route::get('learn/{slug}', fn (string $slug) => app(ArticleController::class)->show($slug, 'en'))->name('articles.show');

Route::get('lt/straipsniai', fn () => app(ArticleController::class)->index('lt'))->name('articles.index.lt');
Route::get('lt/straipsniai/kategorija/{categorySlug}', fn (string $categorySlug) => app(ArticleController::class)->category($categorySlug, 'lt'))->name('articles.category.lt');
Route::get('lt/straipsniai/{slug}', fn (string $slug) => app(ArticleController::class)->show($slug, 'lt'))->name('articles.show.lt');

Route::get('de/artikel', fn () => app(ArticleController::class)->index('de'))->name('articles.index.de');
Route::get('de/artikel/kategorie/{categorySlug}', fn (string $categorySlug) => app(ArticleController::class)->category($categorySlug, 'de'))->name('articles.category.de');
Route::get('de/artikel/{slug}', fn (string $slug) => app(ArticleController::class)->show($slug, 'de'))->name('articles.show.de');

/*
|--------------------------------------------------------------------------
| Locale switch (į sesiją) + debug
|--------------------------------------------------------------------------
*/

Route::get('/locale/{lang}', function (string $lang, Request $request) {
    $lang = in_array($lang, ['en', 'lt', 'de'], true)
        ? $lang
        : config('app.fallback_locale', 'en');

    session(['locale' => $lang]);
    if ($request->cookie('hml_locale') !== $lang) {
        cookie()->queue(cookie()->forever('hml_locale', $lang));
    }

    if ($request->user() && $request->user()->last_locale !== $lang) {
        try {
            $request->user()->forceFill(['last_locale' => $lang])->save();
        } catch (\Throwable) {
        }
    }

    app()->setLocale($lang);

    return back();
})->name('locale.switch');

Route::get('/_csrf-json', function (Request $r) {
    return response()
        ->json(['token' => csrf_token()])
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
        ->header('Pragma', 'no-cache')
        ->header('Expires', '0');
})->name('_csrf.json');

if (app()->environment('local')) {
    Route::get('/_debug/locale', function (Request $request) {
        return response()->json([
            'app_locale' => app()->getLocale(),
            'cookie_locale' => $request->cookie('hml_locale'),
            'session_locale' => session('locale'),
        ]);
    });
}

Route::redirect('/admin/kids-top', 'https://admin.holdmylemonade.com/kids-top')
    ->name('admin.kids-top');

/*
|--------------------------------------------------------------------------
| AI visibility / comparison landing pages
|--------------------------------------------------------------------------
*/
Route::get('/best-chore-apps-for-kids', fn () => app(AiVisibilityLandingController::class)->show('best-chore-apps'))
    ->name('ai-visibility.best-chore-apps');
Route::get('/alternatives/joon', fn () => app(AiVisibilityLandingController::class)->show('joon-alternatives'))
    ->name('ai-visibility.joon-alternatives');
Route::get('/alternatives/busykid', fn () => app(AiVisibilityLandingController::class)->show('busykid-alternatives'))
    ->name('ai-visibility.busykid-alternatives');
Route::get('/alternatives/homey', fn () => app(AiVisibilityLandingController::class)->show('homey-alternatives'))
    ->name('ai-visibility.homey-alternatives');
Route::get('/kids-reward-app-without-money', fn () => app(AiVisibilityLandingController::class)->show('non-cash-rewards'))
    ->name('ai-visibility.non-cash-rewards');

/*
|--------------------------------------------------------------------------
| Onboarding (requires auth but not onboarding completion)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/onboarding', [OnboardingController::class, 'index'])->name('onboarding');
    Route::post('/onboarding/step', [OnboardingController::class, 'updateStep'])->name('onboarding.step');
    Route::post('/onboarding/child', [OnboardingController::class, 'addChild'])->name('onboarding.child');
    Route::post('/onboarding/goal', [OnboardingController::class, 'createGoal'])->name('onboarding.goal');
    Route::post('/onboarding/award', [OnboardingController::class, 'createAward'])->name('onboarding.award');
    Route::post('/onboarding/first-win', [OnboardingController::class, 'firstWin'])->name('onboarding.first-win');
    Route::post('/onboarding/complete', [OnboardingController::class, 'complete'])->name('onboarding.complete');
    Route::post('/onboarding/skip', [OnboardingController::class, 'skip'])->name('onboarding.skip');
    Route::post('/onboarding/role', [OnboardingController::class, 'updateRole'])->name('onboarding.role');

    Route::post('/device-tokens', [DeviceTokensController::class, 'store'])
        ->name('device-tokens.store.web');

    Route::post('/mobile-app-promo/shown', [MobileAppPromoController::class, 'markShown'])
        ->name('mobile-app-promo.shown');
    Route::post('/app-review-prompt/shown', [AppReviewPromptController::class, 'markShown'])
        ->name('app-review-prompt.shown');

    Route::post('/activity/heartbeat', fn () => response()->noContent())
        ->middleware('throttle:12,1')
        ->name('activity.heartbeat');

    Route::get('/extension/connect', [ExtensionConnectController::class, 'show'])
        ->name('extension.connect.show');
    Route::post('/extension/connect/approve', [ExtensionConnectController::class, 'approve'])
        ->name('extension.connect.approve');
});

/*
|--------------------------------------------------------------------------
| Authenticated area (SPA with web session + CSRF cookies)
|--------------------------------------------------------------------------
|
| web.php maršrutai jau turi "web" middleware (sesija, CSRF).
| Čia pridedame "auth" ir, jei ne prod, "UnderConstruction".
|
*/
Route::middleware(array_filter([
    'auth',
    EnsureOnboardingCompleted::class,
    app()->environment('production') ? null : UnderConstruction::class,
]))->group(function () {

    Route::get('/app', function (Request $request, FamilyStartProgressService $familyStartProgress) {
        $continuation = $familyStartProgress->continuationFor($request->user());

        if ($request->user()->needsOnboarding() && ! $continuation) {
            return redirect()->route('onboarding');
        }

        return Inertia::render('Dashboard', [
            'justLoggedIn' => session('just_logged_in'), // 'email' or 'google' or null
            'familyStartContinuation' => $continuation,
            'dashboardSummary' => fn () => $continuation ? null : app(DashboardSummaryController::class)->summaryFor($request),
        ]);
    })->name('dashboard');

    // Backward compatibility for legacy deep links from push notifications.
    Route::get('/dashboard', function (Request $request) {
        return redirect()->route('dashboard', $request->query());
    });

    Route::get('/faq', fn () => Inertia::render('FAQ'))
        ->name('faq');

    /*
    |--------------------------------------------------------------------------
    | Account Switching
    |--------------------------------------------------------------------------
    */
    // State change must be POST to avoid CSRF-prone GET requests
    Route::post('/switch-to-kid/{kidId}', [SwitchAccountController::class, 'switchToKid'])
        ->name('switch.kid');

    Route::post('/switch-back-to-parent', [SwitchAccountController::class, 'switchBackToParent'])
        ->name('switch.parent');

    /*
    |--------------------------------------------------------------------------
    | Unified goals page URL
    |--------------------------------------------------------------------------
    */
    Route::get('/web-goals', function (Request $request) {
        $user = $request->user();
        $query = array_filter([
            'tab' => $request->query('tab'),
            'goal' => $request->query('goal'),
            'create' => $request->query('create'),
            'title' => $request->query('title'),
            'description' => $request->query('description'),
            'lemo' => $request->query('lemo'),
            'target_lemo' => $request->query('target_lemo'),
            'child_id' => $request->query('child_id'),
            'source' => $request->query('source'),
        ], fn ($value) => $value !== null && $value !== '');

        if (! $user) {
            return redirect()->route('dashboard');
        }

        if ($user->role === 'parent') {
            return redirect()->route('goals.parent', $query);
        }

        if ($user->role === 'kid') {
            return redirect()->route('goals.kid', $query);
        }

        return redirect()->route('dashboard');
    })->name('goals.web');

    Route::get('/web-goals/{status}', function (Request $request, string $status) {
        $status = strtolower($status);
        if (! in_array($status, ['pending', 'active', 'completed'], true)) {
            return redirect()->route('goals.web');
        }

        return redirect()->route('goals.web', ['tab' => $status]);
    })->name('goals.web.status');

    /*
    |--------------------------------------------------------------------------
    | Unified statistics URL
    |--------------------------------------------------------------------------
    */
    Route::get('/web-stats', function (Request $request) {
        $user = $request->user();
        $query = array_filter([
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'source' => $request->query('source'),
        ], fn ($value) => $value !== null && $value !== '');

        if (! $user) {
            return redirect()->route('dashboard');
        }

        if ($user->role === 'parent') {
            return redirect()->route('insights.index', $query);
        }

        if ($user->role === 'kid') {
            return redirect()->route('goals.history', $query);
        }

        return redirect()->route('dashboard');
    })->name('stats.web');

    /*
    |--------------------------------------------------------------------------
    | Kid pages
    |--------------------------------------------------------------------------
    */

    Route::get('/goals', [GoalsKidsPageController::class, 'index'])
        ->middleware(KidOnly::class)
        ->name('goals.kid');

    Route::get('/goals/history', [GoalHistoryPageController::class, 'index'])
        ->middleware(KidOnly::class)
        ->name('goals.history');

    // Goal reflections (kid only)
    Route::post('/goals/{goal}/reflection-web', [GoalReflectionsController::class, 'store'])
        ->middleware(KidOnly::class)
        ->name('goals.reflection.store');

    Route::put('/goals/{goal}/reflection-web', [GoalReflectionsController::class, 'update'])
        ->middleware(KidOnly::class)
        ->name('goals.reflection.update');

    Route::delete('/goals/{goal}/reflection-web', [GoalReflectionsController::class, 'destroy'])
        ->middleware(KidOnly::class)
        ->name('goals.reflection.destroy');

    Route::get('/awards', fn () => Inertia::render('Awards/ChildIndex'))
        ->middleware(KidOnly::class)
        ->name('awards.index');

    Route::get('/awards/shop-web', [AwardRedemptionsController::class, 'shop'])
        ->middleware(KidOnly::class)
        ->name('awards.shop.web');

    Route::post('/awards/{award}/saving-goal-web', [AwardRedemptionsController::class, 'setSavingGoal'])
        ->middleware(KidOnly::class)
        ->name('awards.saving-goal.set.web');

    Route::delete('/awards/saving-goal-web', [AwardRedemptionsController::class, 'clearSavingGoal'])
        ->middleware(KidOnly::class)
        ->name('awards.saving-goal.clear.web');

    Route::post('/awards/{award}/redeem-web', [AwardRedemptionsController::class, 'redeem'])
        ->middleware(KidOnly::class)
        ->name('awards.redeem.web');

    Route::get('/awards/redemptions-web', [AwardRedemptionsController::class, 'myRedemptions'])
        ->middleware(KidOnly::class)
        ->name('awards.redemptions.web');

    Route::get('/awards/suggestions-web', [AwardSuggestionsController::class, 'mySuggestions'])
        ->middleware(KidOnly::class)
        ->name('awards.suggestions.web');

    Route::post('/awards/suggestions-web', [AwardSuggestionsController::class, 'store'])
        ->middleware(KidOnly::class)
        ->name('awards.suggestions.store.web');

    Route::put('/awards/suggestions/{suggestion}/update-web', [AwardSuggestionsController::class, 'update'])
        ->middleware(KidOnly::class)
        ->name('awards.suggestions.update.web');

    Route::delete('/awards/suggestions/{suggestion}/delete-web', [AwardSuggestionsController::class, 'destroy'])
        ->middleware(KidOnly::class)
        ->name('awards.suggestions.delete.web');

    // Streaks (kid only)
    Route::get('/streaks-web', [StreakController::class, 'show'])
        ->middleware(KidOnly::class)
        ->name('streaks.web');

    // Family streaks (parents can see all kids' streaks)
    Route::get('/streaks/family-web', [StreakController::class, 'family'])
        ->name('streaks.family.web');

    // All badges (streak + achievement)
    Route::get('/badges/all-web', [StreakController::class, 'allBadges'])
        ->middleware(KidOnly::class)
        ->name('badges.all.web');

    // Award templates
    Route::get('/award-templates', [AwardTemplateController::class, 'index'])
        ->name('award-templates.index');

    Route::post('/award-templates/create-web', [AwardTemplateController::class, 'storeWeb'])
        ->name('award-templates.create-web');

    Route::put('/award-templates/{template}/update-web', [AwardTemplateController::class, 'updateWeb'])
        ->name('award-templates.update-web');

    Route::delete('/award-templates/{template}/delete-web', [AwardTemplateController::class, 'deleteWeb'])
        ->name('award-templates.delete-web');

    /*
    |--------------------------------------------------------------------------
    | Parent: awards manage + redemptions
    |--------------------------------------------------------------------------
    */

    Route::get('/awards/list-web', [AwardsController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('awards.list.web');

    Route::post('/awards/create-web', [AwardsController::class, 'store'])
        ->middleware(ParentOnly::class)
        ->name('awards.store.web');

    Route::delete('/awards/{award}/delete-web', [AwardsController::class, 'destroy'])
        ->middleware(ParentOnly::class)
        ->name('awards.delete.web');

    Route::get('/awards/redemptions-family-web', [AwardRedemptionsController::class, 'familyRedemptions'])
        ->middleware(ParentOnly::class)
        ->name('awards.redemptions.family.web');

    Route::get('/awards/suggestions-family-web', [AwardSuggestionsController::class, 'familySuggestions'])
        ->middleware(ParentOnly::class)
        ->name('awards.suggestions.family.web');

    Route::post('/awards/suggestions/{suggestion}/approve-web', [AwardSuggestionsController::class, 'approve'])
        ->middleware(ParentOnly::class)
        ->name('awards.suggestions.approve.web');

    Route::post('/awards/suggestions/{suggestion}/reject-web', [AwardSuggestionsController::class, 'reject'])
        ->middleware(ParentOnly::class)
        ->name('awards.suggestions.reject.web');

    Route::post('/awards/redemptions/{redemption}/approve-web', [AwardRedemptionsController::class, 'approve'])
        ->middleware(ParentOnly::class)
        ->name('awards.redemptions.approve.web');

    Route::post('/awards/redemptions/{redemption}/reject-web', [AwardRedemptionsController::class, 'reject'])
        ->middleware(ParentOnly::class)
        ->name('awards.redemptions.reject.web');

    Route::put('/awards/{award}/update-web', [AwardsController::class, 'update'])
        ->middleware(ParentOnly::class)
        ->name('awards.update.web');

    /*
    |--------------------------------------------------------------------------
    | Parent: goals pages
    |--------------------------------------------------------------------------
    */

    Route::get('/family-goals', [GoalsParentPageController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('goals.parent');

    Route::get('/challenges', [ChallengesPageController::class, 'index'])
        ->name('challenges.index');

    Route::post('/challenges/reward-settings', [ChallengesPageController::class, 'updateReward'])
        ->middleware(ParentOnly::class)
        ->name('challenges.reward.update');

    Route::get('/insights', [InsightsPageController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('insights.index');

    Route::redirect('/parents/ai-planner', '/weekly-planner')
        ->middleware(ParentOnly::class)
        ->name('parents.ai-planner');

    Route::redirect('/parents/weekly-planner', '/weekly-planner')
        ->middleware(ParentOnly::class)
        ->name('parents.weekly-planner');

    Route::get('/weekly-planner', [AiPlannerPageController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('weekly-planner');

    Route::post('/weekly-planner/apply', [AiPlannerPageController::class, 'apply'])
        ->middleware(ParentOnly::class)
        ->name('weekly-planner.apply');

    Route::post('/parents/weekly-planner/apply', [AiPlannerPageController::class, 'apply'])
        ->middleware(ParentOnly::class)
        ->name('parents.weekly-planner.apply');

    Route::post('/parents/ai-planner/apply', [AiPlannerPageController::class, 'apply'])
        ->middleware(ParentOnly::class)
        ->name('parents.ai-planner.apply');

    Route::post('/insights/state', [InsightStateController::class, 'store'])
        ->middleware(ParentOnly::class)
        ->name('insights.state.store');

    Route::post('/analytics/events', [AnalyticsEventController::class, 'store'])
        ->name('analytics.events.store');

    Route::get('/awards-manage', function (Request $request) {
        $user = $request->user();
        $infinityAwards = [];

        // Get infinity awards for premium families
        $family = \App\Models\Family::find($user->family_id);
        if ($family && $family->hasActivePremium()) {
            $infinityAwards = \App\Models\InfinityAward::where('family_id', $user->family_id)
                ->where('is_active', true)
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get()
                ->map(function ($award) {
                    return [
                        'id' => $award->id,
                        'title' => $award->title,
                        'price_lemo' => $award->price_lemo,
                        'last_generated_at' => $award->last_generated_at?->format('Y-m-d'),
                    ];
                });
        }

        return Inertia::render('Awards/ParentIndex', [
            'infinityAwards' => $infinityAwards,
            'starterPacks' => app(\App\Services\StarterPackService::class)->catalogFor($user),
        ]);
    })
        ->middleware(ParentOnly::class)
        ->name('awards.parent');

    Route::post('/starter-packs/{pack}/install', [StarterPackController::class, 'store'])
        ->middleware(ParentOnly::class)
        ->name('starter-packs.install');

    /*
    |--------------------------------------------------------------------------
    | Parent: children CRUD
    |--------------------------------------------------------------------------
    |
    | Frontas tikisi:
    |  - GET    /children           (children.index)
    |  - POST   /children           (children.store)
    |  - POST   /children/{id} su _method: 'PUT'   → PUT /children/{id} (children.update)
    |  - POST   /children/{id} su _method: 'DELETE'→ DELETE /children/{id} (children.destroy)
    |
    */

    Route::get('/children', [ChildUserController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('children.index');

    Route::post('/children', [ChildUserController::class, 'store'])
        ->middleware([ParentOnly::class, 'throttle:30,1'])
        ->name('children.store');

    Route::put('/children/{child}', [ChildUserController::class, 'update'])
        ->middleware([ParentOnly::class, 'throttle:30,1'])
        ->name('children.update');

    Route::delete('/children/{child}', [ChildUserController::class, 'destroy'])
        ->middleware([ParentOnly::class, 'throttle:30,1'])
        ->name('children.destroy');

    Route::post('/children/{child}/give-lemo', [ChildUserController::class, 'giveLemo'])
        ->middleware([ParentOnly::class, 'throttle:30,1'])
        ->name('children.give-lemo');

    Route::post('/children/{child}/take-lemo', [ChildUserController::class, 'takeLemo'])
        ->middleware([ParentOnly::class, 'throttle:30,1'])
        ->name('children.take-lemo');

    /*
    |--------------------------------------------------------------------------
    | Goals API (web session)
    |--------------------------------------------------------------------------
    */

    Route::get('/goals/list-web', [GoalsController::class, 'listWeb'])
        ->name('goals.list.web');

    // Kūrimui: POST
    Route::post('/goals/create-web', [GoalsController::class, 'store'])
        ->name('goals.store.web');

    // SAFETY fallback GET /goals/create-web
    Route::get('/goals/create-web', function () {
        return response()->json(['message' => 'Use POST for /goals/create-web'], 405);
    })->name('goals.create.web.fallback');

    // Bulk delete: tėvams
    Route::post('/goals/bulk-delete-web', [GoalsController::class, 'bulkDeleteWeb'])
        ->name('goals.bulk-delete.web');

    // Update
    Route::put('/goals/{goal}/update-web', [GoalsController::class, 'update'])
        ->name('goals.update.web');

    // Delete: leidžiam ir POST + _method, ir tiesiog DELETE
    Route::post('/goals/{goal}/delete-web', [GoalsController::class, 'deleteWeb'])
        ->name('goals.delete.web.post');

    Route::delete('/goals/{goal}/delete-web', [GoalsController::class, 'deleteWeb'])
        ->name('goals.delete.web');

    // Complete: gali ir tėvas, ir vaikas (pagal policy)
    Route::post('/goals/{goal}/complete-web', [GoalsController::class, 'complete'])
        ->name('goals.complete.web');

    // Reopen: tėvai gali grąžinti į aktyvius ir atimti suteiktus Lemo
    Route::post('/goals/{goal}/reopen-web', [GoalsController::class, 'reopen'])
        ->middleware(ParentOnly::class)
        ->name('goals.reopen.web');

    // Approve: tik tėvai
    Route::post('/goals/{goal}/approve-web', [GoalsController::class, 'approve'])
        ->middleware(ParentOnly::class)
        ->name('goals.approve.web');

    /*
    |--------------------------------------------------------------------------
    | Goal templates (tėvams ir vaikams)
    |--------------------------------------------------------------------------
    */

    // Sąrašas (naudojamas ir Parent/Kid puslapiuose)
    Route::get('/goal-templates', [GoalTemplateController::class, 'listWeb'])
        ->name('goal-templates');

    // Jei nori, gali pasilikti ir /goal-templates/list-web alias'ą:
    Route::get('/goal-templates/list-web', [GoalTemplateController::class, 'listWeb'])
        ->name('goal-templates.list.web');

    // Sukurti
    Route::post('/goal-templates/store-web', [GoalTemplateController::class, 'storeWeb'])
        ->name('goal-templates.store');

    // Atnaujinti (jei dar nepridėjom, žr. 3 žingsnį, updateWeb metode)
    Route::put('/goal-templates/{template}/update-web', [GoalTemplateController::class, 'updateWeb'])
        ->name('goal-templates.update');

    // Ištrinti
    Route::delete('/goal-templates/{template}/delete-web', [GoalTemplateController::class, 'destroyWeb'])
        ->name('goal-templates.delete');

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    */

    Route::get('/settings', function (Request $request) {
        $user = $request->user();
        $passkeys = [];

        if (
            $user
            && $user->role === 'parent'
            && Schema::hasTable('passkeys')
        ) {
            $passkeys = $user->passkeys()
                ->orderByDesc('last_used_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn ($passkey) => [
                    'id' => $passkey->id,
                    'name' => $passkey->name ?: 'Passkey',
                    'last_used_at' => $passkey->last_used_at?->toDateTimeString(),
                    'created_at' => $passkey->created_at?->toDateTimeString(),
                ])
                ->values()
                ->all();
        }

        return Inertia::render('Settings/Index', [
            'passkeys' => $passkeys,
        ]);
    })->name('settings.index');

    Route::post('/settings/password', [SettingsController::class, 'updatePassword'])
        ->name('settings.password.update');
    Route::delete('/settings/account', [SettingsController::class, 'destroy'])->name('settings.destroy');
    Route::post('/settings/streak-bonus', [SettingsController::class, 'updateStreakBonus'])
        ->name('settings.streak-bonus.update');
    Route::patch('/settings/native-analytics', [SettingsController::class, 'updateNativeAnalytics'])
        ->middleware('throttle:20,1')
        ->name('settings.native-analytics.update');
    Route::post('/settings/notifications', [SettingsController::class, 'updateNotifications'])
        ->name('settings.notifications.update');
    Route::post('/settings/profile-photo', [SettingsController::class, 'updateProfilePhoto'])
        ->name('settings.profile-photo.update');
    Route::delete('/settings/profile-photo', [SettingsController::class, 'destroyProfilePhoto'])
        ->name('settings.profile-photo.destroy');
    Route::post('/settings/passkeys/register/options', [SettingsPasskeyController::class, 'registerOptions'])
        ->middleware('throttle:20,1')
        ->name('settings.passkeys.register.options');
    Route::post('/settings/passkeys/register/verify', [SettingsPasskeyController::class, 'registerVerify'])
        ->middleware('throttle:20,1')
        ->name('settings.passkeys.register.verify');
    Route::delete('/settings/passkeys/{passkey}', [SettingsPasskeyController::class, 'destroy'])
        ->middleware('throttle:20,1')
        ->name('settings.passkeys.destroy');

    Route::get('/unsubscribe/{user}', UnsubscribeController::class)
        ->name('unsubscribe');

    Route::get('/debug/weekly-summary', function (Request $request) {
        abort_unless(app()->environment('local'), 404);
        $familyId = $request->integer('family_id');
        Artisan::call('weekly-summary:send', $familyId ? ['family_id' => $familyId] : []);

        return response()->json([
            'ok' => true,
            'family_id' => $familyId ?: null,
            'output' => Artisan::output(),
        ]);
    })->name('debug.weekly-summary');

    Route::get('/debug/weekend-goal-suggestions', function (Request $request) {
        abort_unless(app()->environment('local'), 404);

        $familyId = $request->integer('family_id');
        $args = [];
        if ($familyId) {
            $args['family_id'] = $familyId;
        }
        if ($request->boolean('force', true)) {
            $args['--force'] = true;
        }
        if ($request->boolean('dry_run')) {
            $args['--dry-run'] = true;
        }

        Artisan::call('weekend-goal-suggestions:send', $args);

        return response()->json([
            'ok' => true,
            'family_id' => $familyId ?: null,
            'force' => (bool) ($args['--force'] ?? false),
            'dry_run' => (bool) ($args['--dry-run'] ?? false),
            'output' => Artisan::output(),
        ]);
    })->name('debug.weekend-goal-suggestions');

    Route::get('/debug/reengagement-goals', function (Request $request) {
        abort_unless(app()->environment('local'), 404);

        $familyId = $request->integer('family_id');
        $userId = $request->integer('user_id');
        $args = [];
        if ($familyId) {
            $args['family_id'] = $familyId;
        }
        if ($userId) {
            $args['--user_id'] = $userId;
        }
        if ($request->boolean('force', true)) {
            $args['--force'] = true;
        }
        if ($request->boolean('dry_run')) {
            $args['--dry-run'] = true;
        }
        if ($request->boolean('any_inactivity')) {
            $args['--any-inactivity'] = true;
        }

        Artisan::call('reengagement-goals:send', $args);

        return response()->json([
            'ok' => true,
            'family_id' => $familyId ?: null,
            'user_id' => $userId ?: null,
            'force' => (bool) ($args['--force'] ?? false),
            'dry_run' => (bool) ($args['--dry-run'] ?? false),
            'any_inactivity' => (bool) ($args['--any-inactivity'] ?? false),
            'output' => Artisan::output(),
        ]);
    })->name('debug.reengagement-goals');

    /*
    |--------------------------------------------------------------------------
    | Family (adults + summary)
    |--------------------------------------------------------------------------
    */

    Route::get('/family/adults', [FamilyAdultsController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('family.adults.index');

    Route::post('/family/adults', [FamilyAdultsController::class, 'store'])
        ->middleware(ParentOnly::class)
        ->name('family.adults.store');

    Route::put('/family/adults/{user}', [FamilyAdultsController::class, 'update'])
        ->middleware(ParentOnly::class)
        ->name('family.adults.update');

    Route::delete('/family/adults/{user}', [FamilyAdultsController::class, 'destroy'])
        ->middleware(ParentOnly::class)
        ->name('family.adults.destroy');

    Route::get('/family', [FamilyController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('family.index');

    Route::post('/family/members/{user}/photo', [FamilyController::class, 'updateMemberPhoto'])
        ->middleware(ParentOnly::class)
        ->name('family.members.photo.update');
    Route::delete('/family/members/{user}/photo', [FamilyController::class, 'destroyMemberPhoto'])
        ->middleware(ParentOnly::class)
        ->name('family.members.photo.destroy');

    Route::get('/family/summary', [FamilyAdultsController::class, 'summary'])
        ->name('family.summary');

    /*
    |--------------------------------------------------------------------------
    | Activity Feed
    |--------------------------------------------------------------------------
    */

    Route::get('/activity-feed', [ActivityController::class, 'feed'])
        ->name('activity.feed');

    Route::post('/goals/{goal}/praise-web', [GoalPraiseController::class, 'store'])
        ->middleware(ParentOnly::class)
        ->name('goals.praise.store');

    Route::get('/dashboard/summary', DashboardSummaryController::class)
        ->name('dashboard.summary');

    Route::post('/dashboard/premium-offer/shown', [DashboardPremiumOfferController::class, 'markShown'])
        ->middleware(ParentOnly::class)
        ->name('dashboard.premium-offer.shown');

    Route::post('/dashboard/product-moments/shown', [DashboardProductMomentController::class, 'markShown'])
        ->name('dashboard.product-moments.shown');

    /*
    |--------------------------------------------------------------------------
    | Premium (localhost/development only)
    |--------------------------------------------------------------------------
    */

    Route::get('/premium', [App\Http\Controllers\PremiumController::class, 'index'])
        ->name('premium.index');

    Route::post('/premium/toggle', [App\Http\Controllers\PremiumController::class, 'toggle'])
        ->name('premium.toggle');

    Route::post('/premium/portal', [App\Http\Controllers\PremiumController::class, 'portal'])
        ->name('premium.portal');

    Route::post('/premium/checkout', [App\Http\Controllers\PremiumController::class, 'checkout'])
        ->name('premium.checkout');

    Route::get('/stripe/success', [App\Http\Controllers\PremiumController::class, 'stripeSuccess'])
        ->middleware([ParentOnly::class, 'verified', 'throttle:10,1'])
        ->name('stripe.success');

    /*
    |--------------------------------------------------------------------------
    | Scheduled Goals (Premium feature, parents only)
    |--------------------------------------------------------------------------
    */

    Route::get('/scheduled-goals', [App\Http\Controllers\ScheduledGoalController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('scheduled-goals.index');

    Route::post('/scheduled-goals', [App\Http\Controllers\ScheduledGoalController::class, 'store'])
        ->middleware(ParentOnly::class)
        ->name('scheduled-goals.store');

    Route::put('/scheduled-goals/{scheduledGoal}', [App\Http\Controllers\ScheduledGoalController::class, 'update'])
        ->middleware(ParentOnly::class)
        ->name('scheduled-goals.update');

    Route::delete('/scheduled-goals/{scheduledGoal}', [App\Http\Controllers\ScheduledGoalController::class, 'destroy'])
        ->middleware(ParentOnly::class)
        ->name('scheduled-goals.destroy');

    // Infinity Awards routes (premium feature for parents)
    Route::get('/infinity-awards', [App\Http\Controllers\InfinityAwardController::class, 'index'])
        ->middleware(ParentOnly::class)
        ->name('infinity-awards.index');

    Route::post('/infinity-awards', [App\Http\Controllers\InfinityAwardController::class, 'store'])
        ->middleware(ParentOnly::class)
        ->name('infinity-awards.store');

    Route::put('/infinity-awards/{infinityAward}', [App\Http\Controllers\InfinityAwardController::class, 'update'])
        ->middleware(ParentOnly::class)
        ->name('infinity-awards.update');

    Route::delete('/infinity-awards/{infinityAward}', [App\Http\Controllers\InfinityAwardController::class, 'destroy'])
        ->middleware(ParentOnly::class)
        ->name('infinity-awards.destroy');

    /*
    |--------------------------------------------------------------------------
    | Debug helpers
    |--------------------------------------------------------------------------
    */

    if (app()->environment('local')) {
        Route::post('/_debug/whoami', function (Request $r) {
            $u = $r->user();

            return response()->json([
                'id' => $u?->id,
                'role' => $u?->role,
                'family_id' => $u?->family_id,
                'email' => $u?->email,
            ]);
        })->name('_debug.whoami');

        Route::post('/_debug/csrf-echo', function (Request $r) {
            $session = $r->session();

            return response()->json([
                'has_session' => $r->hasSession(),
                'session_id' => substr($session?->getId() ?? 'null', 0, 12),
                'session_token_pfx' => substr($session?->token() ?? 'null', 0, 16),
                'hdr_X_CSRF_TOKEN' => substr($r->header('X-CSRF-TOKEN') ?? 'null', 0, 16),
                'hdr_X_XSRF_TOKEN' => substr($r->header('X-XSRF-TOKEN') ?? 'null', 0, 16),
                'cookie_XSRF' => $r->cookies->has('XSRF-TOKEN'),
                'cookie_session' => $r->cookies->has(config('session.cookie')),
                'url' => $r->fullUrl(),
                'method' => $r->method(),
                'host' => $r->getHost(),
                'secure' => $r->isSecure(),
            ]);
        })->name('_debug.csrf.echo.post');

        Route::get('/_debug/csrf-echo', function (Request $r) {
            $s = $r->session();

            return response()->json([
                'has_session' => $r->hasSession(),
                'session_id' => substr($s?->getId() ?? 'null', 0, 12),
                'session_token_pfx' => substr($s?->token() ?? 'null', 0, 16),
                'cookie_keys' => array_keys($r->cookies->all()),
                'host' => $r->getHost(),
                'secure' => $r->isSecure(),
            ]);
        })->name('_debug.csrf.echo');
    }

});

// Breeze/Fortify
require __DIR__.'/auth.php';
