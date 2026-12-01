<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Notifications\ProfileDeletedNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            'isGoogleUser' => ! empty($request->user()->google_id),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Google users don't have a password, so skip password validation for them
        if (empty($user->google_id)) {
            $request->validate([
                'password' => ['required', 'current_password'],
            ]);
        }

        // Capture data before any destructive operations
        $adminEmail = config('services.admin_notifications.email');
        $ip = $request->ip();
        $userAgent = $request->userAgent();
        $deletedAt = now()->toDateTimeString();

        // Capture user data for notification (before deletion)
        $userDataForNotification = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            'role' => $user->role,
            'family_id' => $user->family_id,
            'timezone' => $user->timezone,
            'last_locale' => $user->last_locale,
        ];

        // Avoid re-saving a deleted model through remember-token rotation on logout.
        $user->forceFill(['remember_token' => null])->save();
        Auth::logout();

        try {
            // Delete user
            $user->delete();
        } catch (\Throwable $e) {
            \Log::error('Profile deletion failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }

        // Send admin notification
        if ($adminEmail) {
            try {
                Notification::route('mail', $adminEmail)->notify(
                    new ProfileDeletedNotification(null, [
                        'user_data' => $userDataForNotification,
                        'ip' => $ip,
                        'user_agent' => $userAgent,
                        'deleted_at' => $deletedAt,
                    ])
                );
            } catch (\Throwable $e) {
                \Log::warning('Profile deletion notification failed', ['error' => $e->getMessage()]);
            }
        }

        // Invalidate session
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
