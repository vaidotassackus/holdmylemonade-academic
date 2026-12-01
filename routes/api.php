<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Api\StreakController;
use App\Http\Controllers\Api\V1\ApprovalsController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AwardRedemptionsController;
use App\Http\Controllers\Api\V1\AwardsController;
use App\Http\Controllers\Api\V1\AwardSuggestionsController;
use App\Http\Controllers\Api\V1\BalanceController;
use App\Http\Controllers\Api\V1\DeviceTokensController;
use App\Http\Controllers\Api\V1\ExtensionController;
use App\Http\Controllers\Api\V1\FamilyStreakBonusController;
use App\Http\Controllers\Api\V1\FaqController;
use App\Http\Controllers\Api\V1\GoalProofController;
use App\Http\Controllers\Api\V1\GoalReflectionsController;
use App\Http\Controllers\Api\V1\GoalsController;
use App\Http\Controllers\Api\V1\GoalTemplateController;
use App\Http\Controllers\Api\V1\IdeasController;
use App\Http\Controllers\Api\V1\KidSessionController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NativeAuthController;
use App\Http\Controllers\Api\V1\PasskeysController;
use App\Http\Controllers\Api\V1\RedemptionsController;
use App\Http\Controllers\Api\V1\RewardsController;
use App\Http\Controllers\Api\V1\ScheduledGoalsController;
use App\Http\Controllers\Api\V1\StarterPacksController;
use App\Http\Controllers\Api\V1\SubmissionsController;
use App\Http\Controllers\Api\V1\WalletController;
use App\Http\Controllers\AppReviewPromptController;
use App\Http\Controllers\AwardTemplateController;
use App\Http\Controllers\ChildUserController;
use App\Http\Controllers\DashboardPremiumOfferController;
use App\Http\Controllers\DashboardSummaryController;
use App\Http\Controllers\FamilyAdultsController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\GoalPraiseController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\RevenueCatWebhookController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\Ui\AiPlannerPageController;
use App\Http\Controllers\Ui\ChallengesPageController;
use App\Http\Controllers\Ui\GoalHistoryPageController;
use App\Http\Controllers\Ui\InsightsPageController;
use App\Http\Controllers\Ui\InsightStateController;
use App\Http\Middleware\KidOnly;
use App\Http\Middleware\ParentOnly;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    // The web's other sign-in methods, ending in a token (native app).
    Route::post('/auth/magic-link', [NativeAuthController::class, 'requestMagicLink'])->middleware('throttle:6,1');
    Route::post('/auth/magic-link/consume', [NativeAuthController::class, 'consumeMagicLink'])->middleware('throttle:10,1');
    Route::post('/auth/passkey/options', [NativeAuthController::class, 'passkeyOptions'])->middleware('throttle:20,1');
    Route::post('/auth/passkey/verify', [NativeAuthController::class, 'verifyPasskey'])->middleware('throttle:20,1');
    Route::post('/auth/handoff', [NativeAuthController::class, 'claimHandoff'])->middleware('throttle:10,1');
    Route::post('/auth/apple', [NativeAuthController::class, 'apple'])->middleware('throttle:10,1');
    Route::post('/auth/exchange', [NativeAuthController::class, 'exchangeLegacyToken'])
        ->middleware(['auth:sanctum', 'throttle:10,1']);
    // The old Android app (a WebView) kept its sign-in in cookies; the
    // native app trades them for a token once. The cookie and session
    // middleware are here only for this route: the API has no sessions.
    Route::post('/auth/exchange-session', [NativeAuthController::class, 'exchangeWebSession'])
        ->middleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            'throttle:10,1',
        ]);
    Route::post('/extension/connect/init', [ExtensionController::class, 'initConnect'])
        ->middleware('throttle:30,1');
    Route::get('/extension/connect/poll', [ExtensionController::class, 'pollConnect'])
        ->middleware('throttle:120,1');
});

Route::middleware(['auth:sanctum'])
    ->prefix('v1')
    ->group(function () {
        Route::get('/extension/family', [ExtensionController::class, 'familySummary']);
        Route::get('/extension/metrics', [ExtensionController::class, 'metrics']);
        Route::get('/extension/goals', [ExtensionController::class, 'goals']);
        Route::post('/extension/goals', [ExtensionController::class, 'createGoal']);
        Route::post('/extension/goals/{goal}/approve', [ExtensionController::class, 'approveGoal']);
    });

// Visi šitie endpoint'ai reikalauja prisijungusio vartotojo per Sanctum
Route::middleware(['auth:sanctum', 'touch_device_token'])
    ->prefix('v1')
    ->group(function () {

        // Goals (vaikas ir tėvai)
        Route::get('/goals', [GoalsController::class, 'index']);
        Route::post('/goals', [GoalsController::class, 'store']);
        Route::put('/goals/{goal}', [GoalsController::class, 'update']);
        Route::delete('/goals/{goal}', [GoalsController::class, 'destroy']);
        Route::post('/goals/{goal}/approve', [GoalsController::class, 'approve']);
        Route::post('/goals/{goal}/complete', [GoalsController::class, 'complete']);
        Route::post('/goals/{goal}/reopen', [GoalsController::class, 'reopen'])
            ->middleware(ParentOnly::class);
        Route::post('/goals/{goal}/praise', [GoalPraiseController::class, 'store'])
            ->middleware(ParentOnly::class);
        Route::post('/goals/bulk-delete', [GoalsController::class, 'bulkDeleteWeb'])
            ->middleware(ParentOnly::class);

        // A photo as proof of a finished goal (the kid whose goal it is, or a parent).
        Route::post('/goals/{goal}/proof', [GoalProofController::class, 'store'])
            ->middleware('throttle:30,1');
        Route::delete('/goals/{goal}/proof', [GoalProofController::class, 'destroy'])
            ->middleware('throttle:30,1');

        // A kid's finished goals: calendar, stats and what they wrote about each.
        Route::get('/goals/history', [GoalHistoryPageController::class, 'json'])
            ->middleware(KidOnly::class);
        Route::post('/goals/{goal}/reflection', [GoalReflectionsController::class, 'store'])
            ->middleware([KidOnly::class, 'throttle:30,1']);
        Route::put('/goals/{goal}/reflection', [GoalReflectionsController::class, 'update'])
            ->middleware([KidOnly::class, 'throttle:30,1']);
        Route::delete('/goals/{goal}/reflection', [GoalReflectionsController::class, 'destroy'])
            ->middleware(KidOnly::class);

        // Vaiko submission'ai
        Route::post('/occurrences/{occurrence}/submit', [SubmissionsController::class, 'submit']);
        Route::post('/occurrences/{occurrence}/evidence', [SubmissionsController::class, 'uploadEvidence']);

        // Tėvų approval'ai
        Route::post('/submissions/{submission}/approve', [ApprovalsController::class, 'approve']);
        Route::post('/submissions/{submission}/reject', [ApprovalsController::class, 'reject']);

        // Wallet & balance
        Route::get('/wallet', [WalletController::class, 'show']);
        Route::get('/balance', [BalanceController::class, 'show']);

        // Rewards vaikui
        Route::get('/rewards', [RewardsController::class, 'index']);
        Route::post('/rewards/{reward}/redeem', [RewardsController::class, 'redeem']);

        // Redemptions tėvui
        Route::get('/redemptions', [RedemptionsController::class, 'index']);
        Route::get('/redemptions/{redemption}', [RedemptionsController::class, 'show'])
            ->whereNumber('redemption');
        Route::post('/redemptions/{redemption}/approve', [RedemptionsController::class, 'approve']);
        Route::post('/redemptions/{redemption}/reject', [AwardRedemptionsController::class, 'reject'])
            ->middleware(ParentOnly::class);

        // Awards (tėvai kuria)
        Route::get('/awards', [AwardsController::class, 'index']);
        Route::post('/awards', [AwardsController::class, 'store']);
        // The reward a kid saves for. Before `/awards/{award}`, which would
        // otherwise read "saving-goal" as an id.
        Route::delete('/awards/saving-goal', [AwardRedemptionsController::class, 'clearSavingGoal'])
            ->middleware(KidOnly::class);
        Route::post('/awards/{award}/saving-goal', [AwardRedemptionsController::class, 'setSavingGoal'])
            ->middleware([KidOnly::class, 'throttle:30,1']);
        Route::delete('/awards/{award}', [AwardsController::class, 'destroy']);

        // Kids' wish list: kids suggest rewards, parents approve or decline.
        Route::get('/award-suggestions/mine', [AwardSuggestionsController::class, 'mySuggestions']);
        Route::post('/award-suggestions', [AwardSuggestionsController::class, 'store'])->middleware('throttle:30,1');
        Route::put('/award-suggestions/{suggestion}', [AwardSuggestionsController::class, 'update'])->middleware('throttle:30,1');
        Route::delete('/award-suggestions/{suggestion}', [AwardSuggestionsController::class, 'destroy']);

        // Goal templates: the web lets kids and parents read and save them.
        Route::get('/goal-templates', [GoalTemplateController::class, 'listWeb']);
        Route::post('/goal-templates', [GoalTemplateController::class, 'storeWeb'])->middleware('throttle:30,1');
        Route::put('/goal-templates/{template}', [GoalTemplateController::class, 'updateWeb'])->middleware('throttle:30,1');
        Route::delete('/goal-templates/{template}', [GoalTemplateController::class, 'destroyWeb']);

        // The web's goal and reward idea catalogs, in the request's language.
        Route::get('/ideas/goals', [IdeasController::class, 'goals']);
        Route::get('/ideas/awards', [IdeasController::class, 'awards']);

        // Vaiko shop (rodo ką galima pirkti)
        Route::get('/awards/shop', [AwardRedemptionsController::class, 'shop']);
        Route::post('/awards/{award}/redeem', [AwardRedemptionsController::class, 'redeem']);

        // Leaderboard
        Route::get('/leaderboard/family', [LeaderboardController::class, 'family']);

        // Streaks & Badges (kid only)
        Route::get('/streaks', [StreakController::class, 'show']);
        Route::get('/streaks/badges', [StreakController::class, 'badges']);
        Route::get('/badges/all', [StreakController::class, 'allBadges']);

        // Native app (v2): profile, account, home and family management.
        // Most of these reuse the web controllers, which already answer JSON.
        Route::get('/me', [MeController::class, 'show']);
        Route::patch('/me/notifications', [MeController::class, 'updateNotifications']);
        Route::put('/me/password', [MeController::class, 'updatePassword'])
            ->middleware('throttle:6,1');
        Route::delete('/me', [MeController::class, 'destroy'])
            ->middleware('throttle:3,1');
        // The profile photo, for parents and kids, as in web settings.
        Route::post('/me/photo', [SettingsController::class, 'updateProfilePhoto'])
            ->middleware('throttle:20,1');
        Route::delete('/me/photo', [SettingsController::class, 'destroyProfilePhoto']);

        Route::get('/dashboard', DashboardSummaryController::class);
        Route::get('/activity', [ActivityController::class, 'feed']);

        // The web's FAQ, in the request's language.
        Route::get('/faq', FaqController::class);

        // This week's family challenges (Premium), for parents and kids.
        Route::get('/challenges', [ChallengesPageController::class, 'json']);

        Route::middleware(ParentOnly::class)->group(function () {
            Route::get('/kids', [ChildUserController::class, 'index']);
            Route::post('/kids', [ChildUserController::class, 'store'])->middleware('throttle:30,1');
            Route::put('/kids/{child}', [ChildUserController::class, 'update'])->middleware('throttle:30,1');
            Route::delete('/kids/{child}', [ChildUserController::class, 'destroy'])->middleware('throttle:30,1');
            Route::post('/kids/{child}/give-lemo', [ChildUserController::class, 'giveLemo'])->middleware('throttle:30,1');
            Route::post('/kids/{child}/take-lemo', [ChildUserController::class, 'takeLemo'])->middleware('throttle:30,1');
            // Kid mode on the parent's phone (native app).
            Route::post('/kids/{child}/session', [KidSessionController::class, 'store'])->middleware('throttle:30,1');
            Route::get('/family/streaks', [StreakController::class, 'family']);
            Route::put('/challenges/reward', [ChallengesPageController::class, 'updateReward'])
                ->middleware('throttle:30,1');
            // Starter packs: a ready set of goals and rewards in one tap.
            Route::get('/starter-packs', [StarterPacksController::class, 'index']);
            Route::post('/starter-packs/{pack}/install', [StarterPacksController::class, 'store'])
                ->middleware('throttle:10,1');

            // Family insights (Premium).
            Route::get('/insights', [InsightsPageController::class, 'json']);
            // Hide a nudge for a day, or for two weeks once it was acted on.
            Route::post('/insights/state', [InsightStateController::class, 'store'])
                ->middleware('throttle:60,1');

            // A parent's passkeys, as in web settings.
            Route::get('/passkeys', [PasskeysController::class, 'index']);
            Route::post('/passkeys/options', [PasskeysController::class, 'options'])
                ->middleware('throttle:20,1');
            Route::post('/passkeys', [PasskeysController::class, 'store'])
                ->middleware('throttle:20,1');
            Route::delete('/passkeys/{passkey}', [PasskeysController::class, 'destroy'])
                ->middleware('throttle:20,1');

            // The weekly planner: ready weeks of goals to pick from and add.
            Route::get('/weekly-planner', [AiPlannerPageController::class, 'json'])
                ->middleware('throttle:60,1');
            Route::post('/weekly-planner/apply', [AiPlannerPageController::class, 'apply'])
                ->middleware('throttle:10,1');

            // The first steps of a new parent, finished or skipped in the app.
            Route::post('/onboarding/complete', [OnboardingController::class, 'complete'])
                ->middleware('throttle:20,1');
            Route::post('/onboarding/skip', [OnboardingController::class, 'skip'])
                ->middleware('throttle:20,1');

            // The rating prompt was shown: a parent is asked once.
            Route::post('/app-review-prompt/shown', [AppReviewPromptController::class, 'markShown'])
                ->middleware('throttle:20,1');

            // The Premium offer on Today is shown to a family once.
            Route::post('/dashboard/premium-offer/shown', [DashboardPremiumOfferController::class, 'markShown'])
                ->middleware('throttle:20,1');

            // A parent sets a kid's photo; the primary adult another adult's.
            Route::post('/family/members/{user}/photo', [FamilyController::class, 'updateMemberPhoto'])
                ->middleware('throttle:20,1');
            Route::delete('/family/members/{user}/photo', [FamilyController::class, 'destroyMemberPhoto']);

            // The adults of the family: the primary adult invites, edits and
            // removes; the web controller already answers JSON.
            Route::get('/family/adults', [FamilyAdultsController::class, 'index']);
            Route::post('/family/adults', [FamilyAdultsController::class, 'store'])->middleware('throttle:10,1');
            Route::put('/family/adults/{user}', [FamilyAdultsController::class, 'update'])->middleware('throttle:30,1');
            Route::delete('/family/adults/{user}', [FamilyAdultsController::class, 'destroy'])->middleware('throttle:10,1');

            // Whether the family's app devices share usage analytics that are
            // not tied to an account (on unless a parent turns it off).
            Route::patch('/family/native-analytics', [SettingsController::class, 'updateNativeAnalytics'])
                ->middleware('throttle:30,1');

            // The streak bonus rule (Premium, primary adult), as in web settings.
            Route::put('/family/streak-bonus', FamilyStreakBonusController::class)
                ->middleware('throttle:30,1');

            // Rewards the way the web runs them: edit, templates, the wish list.
            Route::put('/awards/{award}', [AwardsController::class, 'update'])->middleware('throttle:60,1');
            Route::get('/award-templates', [AwardTemplateController::class, 'index']);
            Route::post('/award-templates', [AwardTemplateController::class, 'storeWeb'])->middleware('throttle:30,1');
            Route::put('/award-templates/{template}', [AwardTemplateController::class, 'updateWeb'])->middleware('throttle:30,1');
            Route::delete('/award-templates/{template}', [AwardTemplateController::class, 'deleteWeb']);
            Route::get('/award-suggestions', [AwardSuggestionsController::class, 'familySuggestions']);
            Route::post('/award-suggestions/{suggestion}/approve', [AwardSuggestionsController::class, 'approve']);
            Route::post('/award-suggestions/{suggestion}/reject', [AwardSuggestionsController::class, 'reject']);

            // Routines (scheduled goals, Premium).
            Route::get('/scheduled-goals', [ScheduledGoalsController::class, 'index']);
            Route::post('/scheduled-goals', [ScheduledGoalsController::class, 'store'])->middleware('throttle:30,1');
            Route::put('/scheduled-goals/{scheduledGoal}', [ScheduledGoalsController::class, 'update'])->middleware('throttle:30,1');
            Route::delete('/scheduled-goals/{scheduledGoal}', [ScheduledGoalsController::class, 'destroy']);
        });

        // helper: dabartinis vartotojas
        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        Route::post('/activity/heartbeat', fn () => response()->noContent())
            ->middleware('throttle:12,1');

        // device tokens for push notifications
        Route::post('/device-tokens', [DeviceTokensController::class, 'store']);
        Route::post('/device-tokens/live-activity', [DeviceTokensController::class, 'liveActivity']);
    });

// sveikatos check
Route::get('/ping', fn () => response()->json(['ok' => true]));

// Stripe webhooks (no auth)
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle']);
Route::post('/revenuecat/webhook', [RevenueCatWebhookController::class, 'handle']);
