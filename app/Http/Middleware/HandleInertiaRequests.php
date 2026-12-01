<?php

namespace App\Http\Middleware;

use App\Services\FamilyCountryInferenceService;
use App\Services\WalletService;
use App\Services\WeeklyGoalRankingService;
use App\Support\AvatarManager;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     */
    public function share(Request $request): array
    {
        // Plain JSON endpoints do not serialize Inertia props.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            if ($user = $request->user()) {
                $this->syncUserContext($request, $user, app()->getLocale());
            }

            return parent::share($request);
        }

        /** ---------------- Locale ---------------- */
        // Locale is resolved in SetLocale middleware. Here we only reuse it.
        $validLocales = ['en', 'lt', 'de'];
        $locale = app()->getLocale();
        if (! in_array($locale, $validLocales, true)) {
            $locale = config('app.fallback_locale', 'en');
            app()->setLocale($locale);
        }
        if ($request->session()->get('locale') !== $locale) {
            $request->session()->put('locale', $locale);
        }

        /** ---------------- User + balansas ---------------- */
        $user = $request->user();

        // Apskaičiuojame balansą vieną kartą (be lazy closure)
        $balance = 0;
        $isPremium = false;
        $isPrimary = false;
        $roleInFamily = null;
        $family = null;
        $referralCode = null;
        $referralCooldownUntil = null;
        $globalWeeklyRank = null;
        $showMobileAppPromo = false;
        $showAppReviewPrompt = false;
        if ($user) {
            try {
                /** @var WalletService $wallet */
                $wallet = app(WalletService::class);
                $balance = (int) $wallet->getBalance($user->id);
            } catch (\Throwable $e) {
                // Nenumušinėjam atsakymo, jei kas nors nutiko balanso servise
                $balance = 0;
            }

            // Get premium status from family and is_primary from family_members
            if ($user->family_id) {
                $family = $user->family;
                $isPremium = $family ? $family->hasActivePremium() : false;
                if ($family) {
                    $referralCode = $family->ensureReferralCode();
                    if ($family->last_referral_rewarded_at) {
                        $referralCooldownUntil = $family->last_referral_rewarded_at->copy()->addMonths(3);
                    }
                }

                // Get is_primary and role_in_family from family_members table
                $familyMember = \App\Models\FamilyMember::where('user_id', $user->id)
                    ->where('family_id', $user->family_id)
                    ->first();
                if ($familyMember) {
                    $isPrimary = (bool) $familyMember->is_primary;
                    $roleInFamily = $familyMember->role_in_family;
                }
            }

            $this->syncUserContext($request, $user, $locale);

            $globalWeeklyRank = app(WeeklyGoalRankingService::class)->currentForKid($user);

            $showMobileAppPromo = ! $this->isNativeAppRequest($request)
                && ! $request->session()->get('demo_mode', false)
                && ! $request->session()->has('original_parent_id')
                && ! $user->needsOnboarding()
                && $user->mobile_app_promo_shown_at === null
                && ! $user->deviceTokens()->exists();

            $showAppReviewPrompt = $this->isNativeAppRequest($request)
                && $user->role === 'parent'
                && $user->app_review_prompt_shown_at === null
                && ! $request->session()->get('demo_mode', false)
                && ! $request->session()->has('original_parent_id')
                && ! $user->needsOnboarding()
                && $this->familyHasEarnedTheAsk($user);
        }

        /** ---------------- Kids list for parents (account switching) ---------------- */
        $kids = [];
        if ($user && $user->role === 'parent' && $user->family_id) {
            $kids = \App\Models\User::where('family_id', $user->family_id)
                ->where('role', 'kid')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'username', 'avatar_path'])
                ->map(fn ($kid) => [
                    'id' => $kid->id,
                    'name' => $kid->name,
                    'email' => $kid->email,
                    'username' => $kid->username,
                    'avatar_url' => AvatarManager::url($kid->avatar_path),
                ])
                ->toArray();
        }

        /** ---------------- A kid's place in the family (their colour in the v3 look) ---------------- */
        // Oldest account first, counted from 0. The apps give the kid's pastel the same way.
        $familyPlace = null;
        if ($user && $user->role === 'kid' && $user->family_id) {
            $familyPlace = \App\Models\User::where('family_id', $user->family_id)
                ->where('role', 'kid')
                ->where('id', '<', $user->id)
                ->count();
        }

        /** ---------------- Original parent ID (for switching back) ---------------- */
        $originalParentId = $request->session()->get('original_parent_id');

        return array_merge(parent::share($request), [
            // Programos pavadinimas (naudojamas Welcome/footeryje)
            'appName' => config('app.name', 'Hold My Lemonade'),

            // Aktyvi lokalė: jau paimta iš sesijos ir uždėta per app()->setLocale()
            'locale' => $locale,

            // CSRF token (formoms/Logout)
            'csrf_token' => csrf_token(),

            // Ar prisijungęs
            'isAuthenticated' => (bool) $user,

            // Bendras balansas (skaičius)
            'balance' => $balance,

            // Autentifikuoto vartotojo info
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'username' => $user->username,              // 👈 pridėta
                    'avatar_url' => AvatarManager::url($user->avatar_path),
                    'role' => $user->role,
                    'family_id' => $user->family_id ?? null,
                    'role_in_family' => $roleInFamily,  // From family_members
                    'is_primary' => $isPrimary,  // From family_members
                    'is_premium' => $isPremium,  // From family
                    'balance' => $balance,
                    'global_weekly_rank' => $globalWeeklyRank,
                    'family_place' => $familyPlace,
                    'notification_prefs' => $user->notification_prefs ?? null,
                ] : null,
                'family' => $family ? [
                    'id' => $family->id,
                    'referral_code' => $referralCode,
                    'referral_cooldown_until' => $referralCooldownUntil?->toDateTimeString(),
                    'streak_bonus_enabled' => (bool) $family->streak_bonus_enabled,
                    'streak_bonus_type' => $family->streak_bonus_type ?? 'percent',
                    'streak_bonus_value' => (int) ($family->streak_bonus_value ?? 10),
                    'streak_bonus_milestone' => (int) ($family->streak_bonus_milestone ?? 7),
                    'native_analytics_enabled' => (bool) $family->native_analytics_enabled,
                    'native_analytics_preference_updated_at' => $family->native_analytics_preference_updated_at?->toDateTimeString(),
                ] : null,
            ],

            // Flash žinutės
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],

            // Kids list for parents (account switching)
            'kids' => $kids,

            // Original parent ID (for switching back from kid account)
            'originalParentId' => $originalParentId,

            // URL props for language switcher
            'currentUrl' => $request->url(),
            'currentPath' => $request->path(),
            'baseUrl' => config('app.url'),

            // Runtime Ziggy config from current request origin/location
            'ziggy' => fn () => array_merge((new Ziggy)->toArray(), [
                'location' => $request->fullUrl(),
            ]),

            // Demo mode flag
            'isDemo' => session('demo_mode', false),

            // Vienkartinis native programėlės pasiūlymas web vartotojams.
            'showMobileAppPromo' => $showMobileAppPromo,
            'showAppReviewPrompt' => $showAppReviewPrompt,
        ]);
    }

    private function syncUserContext(Request $request, \App\Models\User $user, string $locale): void
    {
        $timezone = $request->header('X-User-Timezone');
        $changes = [];
        if ($user->last_locale !== $locale) {
            $changes['last_locale'] = $locale;
        }
        if ($timezone && $this->isValidTimezone($timezone) && $user->timezone !== $timezone) {
            $changes['timezone'] = $timezone;
        }
        if ($changes !== []) {
            try {
                $user->forceFill($changes)->save();
            } catch (\Throwable) {
            }
        }
        try {
            app(FamilyCountryInferenceService::class)->applyToUserFamily($request, $user, $timezone, $locale);
        } catch (\Throwable) {
        }
    }

    private function isValidTimezone(string $timezone): bool
    {
        return in_array($timezone, \DateTimeZone::listIdentifiers(), true);
    }

    /**
     * Only ask a family that has actually seen the product work.
     *
     * Asking after a single completed goal invites a rating for something the
     * family has not really used yet, which is worse than not asking at all.
     */
    private function familyHasEarnedTheAsk(\App\Models\User $user): bool
    {
        return \App\Support\AppReviewPrompt::earnedBy($user);
    }

    private function isNativeAppRequest(Request $request): bool
    {
        $source = strtolower((string) $request->query('hml_source', ''));
        $client = strtolower((string) $request->header('X-HML-Client', ''));

        return in_array($source, ['native_app', 'ios_app', 'android_app'], true)
            || $client === 'app'
            || $request->header('X-Device-Token') !== null
            || preg_match('/HoldMyLemonadeApp\/(?:ios|android)/i', (string) $request->userAgent()) === 1;
    }
}
