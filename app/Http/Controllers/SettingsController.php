<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AccountSecurityService;
use App\Services\FamilyActivityLogger;
use App\Services\StreakBonusSettings;
use App\Support\AvatarManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rules\Password;

class SettingsController extends Controller
{
    public function updateProfilePhoto(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:20480'],
        ]);

        $oldPath = $user->avatar_path;
        $newPath = AvatarManager::store($validated['photo']);

        $user->forceFill(['avatar_path' => $newPath])->save();
        AvatarManager::delete($oldPath);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Profile photo updated.',
                'avatar_url' => AvatarManager::url($newPath),
            ]);
        }

        return redirect()->route('settings.index')
            ->with('success', 'Profile photo updated.');
    }

    public function destroyProfilePhoto(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 403);

        $oldPath = $user->avatar_path;
        $user->forceFill(['avatar_path' => null])->save();
        AvatarManager::delete($oldPath);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Profile photo removed.',
                'avatar_url' => null,
            ]);
        }

        return redirect()->route('settings.index')
            ->with('success', 'Profile photo removed.');
    }

    /**
     * Atnaujina slaptažodį.
     */
    public function updatePassword(Request $request, AccountSecurityService $security)
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                'string',
                Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised(),
                'confirmed', // tikrina password_confirmation
            ],
        ], [
            'current_password.current_password' => 'Neteisingas dabartinis slaptažodis.',
            'password.confirmed' => 'Naujas slaptažodis nesutampa su pakartojimu.',
        ]);

        $security->changePassword($user, $validated['password']);
        $request->session()->regenerate(true);

        return redirect()
            ->route('settings.index')
            ->with('success', 'Slaptažodis atnaujintas sėkmingai.');
    }

    /**
     * Galutinai ištrina vartotojo paskyrą.
     */
    public function destroy(Request $request, AccountDeletionService $accounts)
    {
        $user = $request->user();

        // Log out first so the session guard never touches a deleted row.
        Auth::logout();

        $accounts->delete($user, $request->ip(), $request->userAgent());

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')
            ->with('success', 'Your account has been deleted.');
    }

    /**
     * Update streak bonus settings (family-wide).
     */
    public function updateStreakBonus(Request $request, StreakBonusSettings $streakBonusSettings)
    {
        $user = $request->user();

        if (! $user || $user->role !== 'parent') {
            return redirect()->route('settings.index')
                ->with('error', 'Only parents can update streak bonus settings.');
        }

        $familyMember = FamilyMember::where('user_id', $user->id)
            ->where('family_id', $user->family_id)
            ->first();

        if (! $familyMember || ! $familyMember->is_primary) {
            return redirect()->route('settings.index')
                ->with('error', 'Only the primary parent can update streak bonus settings.');
        }

        $family = Family::find($user->family_id);
        if (! $family) {
            return redirect()->route('settings.index')
                ->with('error', 'Family not found.');
        }

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'integer', 'min:1'],
        ]);

        if ($validated['type'] === 'percent' && $validated['value'] > 100) {
            return redirect()->route('settings.index')
                ->with('error', 'Percentage bonus cannot exceed 100%.');
        }

        $streakBonusSettings->update($user, $family, [
            'enabled' => (bool) $validated['enabled'],
            'type' => $validated['type'],
            'value' => (int) $validated['value'],
        ]);

        return redirect()->route('premium.index')
            ->with('success', 'Streak bonus settings updated.');
    }

    /**
     * Update the family-wide native app analytics preference.
     */
    public function updateNativeAnalytics(Request $request, FamilyActivityLogger $activityLogger)
    {
        $user = $request->user();

        abort_unless($user && $user->role === 'parent' && $user->family_id, 403);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $family = Family::findOrFail($user->family_id);
        $wasEnabled = (bool) $family->native_analytics_enabled;
        $enabled = (bool) $validated['enabled'];

        $family->update([
            'native_analytics_enabled' => $enabled,
            'native_analytics_preference_updated_at' => now(),
        ]);

        if ($wasEnabled !== $enabled) {
            $activityLogger->recordSettingChange(
                $user,
                'native_analytics',
                $enabled ? 'enabled' : 'disabled',
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'enabled' => $enabled,
                'updated_at' => $family->native_analytics_preference_updated_at?->toDateTimeString(),
            ]);
        }

        return redirect()->route('settings.index')
            ->with('success', 'App analytics preference updated.');
    }

    /**
     * Update notification preferences (per user).
     */
    public function updateNotifications(Request $request, FamilyActivityLogger $activityLogger)
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('settings.index')
                ->with('error', 'You must be logged in.');
        }

        $allowed = array_keys(User::NOTIFICATION_DEFAULTS);
        $validated = $request->validate([
            'notifications' => ['required', 'array'],
            'notifications.*' => ['boolean'],
        ]);

        $prefs = [];
        foreach ($allowed as $key) {
            $prefs[$key] = (bool) ($validated['notifications'][$key] ?? true);
        }

        $before = $user->notification_prefs;
        $user->update(['notification_prefs' => $prefs]);
        $activityLogger->recordNotificationChanges($user, $before, $prefs);

        return redirect()->route('settings.index')
            ->with('success', 'Notification settings updated.');
    }
}
