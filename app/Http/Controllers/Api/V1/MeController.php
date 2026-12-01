<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AccountSecurityService;
use App\Services\FamilyActivityLogger;
use App\Support\AvatarManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The signed-in account for native apps: a curated profile instead of the raw
 * User model, plus the account actions that the web keeps behind a session.
 */
class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(self::profile($request->user()));
    }

    /**
     * Partial update: only the keys sent change. Unknown keys are rejected.
     */
    public function updateNotifications(Request $request, FamilyActivityLogger $activityLogger): JsonResponse
    {
        $user = $request->user();
        $allowed = array_keys(User::NOTIFICATION_DEFAULTS);

        $validated = $request->validate([
            'notifications' => ['required', 'array', 'min:1'],
            'notifications.*' => ['boolean'],
        ]);

        $unknown = array_diff(array_keys($validated['notifications']), $allowed);
        if ($unknown !== []) {
            return response()->json([
                'message' => __('validation.in', ['attribute' => 'notifications']),
                'errors' => ['notifications' => [implode(', ', $unknown)]],
            ], 422);
        }

        $before = $user->notification_prefs;
        $prefs = self::notificationPrefs($user);
        foreach ($validated['notifications'] as $key => $value) {
            $prefs[$key] = (bool) $value;
        }

        $user->update(['notification_prefs' => $prefs]);
        $activityLogger->recordNotificationChanges($user, $before, $prefs);

        return response()->json(['notification_prefs' => $prefs]);
    }

    /**
     * Changing the password signs out every device. The calling device gets a
     * fresh token in the response so it stays signed in.
     */
    public function updatePassword(Request $request, AccountSecurityService $security): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => [
                'required',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised(),
                'confirmed',
            ],
        ]);

        $current = $user->currentAccessToken();
        $tokenName = $current instanceof PersonalAccessToken ? $current->name : 'mobile';
        $security->changePassword($user, $validated['password']);

        return response()->json([
            'token' => $user->createToken($tokenName)->plainTextToken,
        ]);
    }

    /**
     * In-app account deletion (App Store guideline 5.1.1(v)). The app must send
     * `confirm: "DELETE"` so a stray request cannot remove an account.
     */
    public function destroy(Request $request, AccountDeletionService $accounts): JsonResponse
    {
        $request->validate([
            'confirm' => ['required', 'string', Rule::in(['DELETE'])],
        ]);

        $accounts->delete($request->user(), $request->ip(), $request->userAgent());

        return response()->json(['deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function profile(User $user): array
    {
        $family = $user->family;
        $isPremium = $family ? $family->hasActivePremium() : (bool) $user->is_premium;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            'role' => $user->role === 'parent' ? 'parent' : 'kid',
            'avatar_url' => AvatarManager::url($user->avatar_path),
            'locale' => $user->last_locale ?? app()->getLocale(),
            'timezone' => $user->preferredTimezone(),
            'family_id' => $user->family_id,
            'is_premium' => $isPremium,
            'is_primary_adult' => $user->role === 'parent' && $user->isPrimaryAdult(),
            'family' => $family ? [
                'id' => $family->id,
                'name' => $family->name,
                'is_premium' => $isPremium,
                // The same rule the web shares with every page (HandleInertiaRequests).
                'streak_bonus' => [
                    'enabled' => (bool) $family->streak_bonus_enabled,
                    'type' => $family->streak_bonus_type ?? 'percent',
                    'value' => (int) ($family->streak_bonus_value ?? 10),
                    'milestone' => (int) ($family->streak_bonus_milestone ?? 7),
                ],
                // Usage analytics from the family's app devices, not tied to
                // an account: on unless a parent turned it off.
                'native_analytics_enabled' => (bool) ($family->native_analytics_enabled ?? true),
                // Parents invite other families; kids have nothing to share.
                'referral' => $user->role === 'parent' ? self::referral($family) : null,
            ] : null,
            'notification_prefs' => self::notificationPrefs($user),
        ];
    }

    /**
     * The family's invite code and link, as the web builds them
     * ("/register?ref=CODE"), and when the next reward can be earned.
     *
     * @return array<string, mixed>
     */
    private static function referral(Family $family): array
    {
        $code = $family->ensureReferralCode();

        return [
            'code' => $code,
            'link' => rtrim((string) config('app.url'), '/').'/register?ref='.$code,
            'cooldown_until' => $family->last_referral_rewarded_at?->copy()->addMonths(3)->toIso8601String(),
        ];
    }

    /**
     * Every known preference with the user's choice or its default.
     *
     * @return array<string, bool>
     */
    private static function notificationPrefs(User $user): array
    {
        $prefs = [];
        foreach (array_keys(User::NOTIFICATION_DEFAULTS) as $key) {
            $prefs[$key] = $user->notificationEnabled($key);
        }

        return $prefs;
    }
}
