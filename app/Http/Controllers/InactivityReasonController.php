<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\InactivityReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InactivityReasonController extends Controller
{
    /** The link from the email: shows the page, stores nothing yet. */
    public function show(Request $request, User $user, string $reason): Response
    {
        abort_unless($request->hasValidSignature() && in_array($reason, InactivityReason::REASONS, true), 403);

        if ($user->last_locale) {
            app()->setLocale($user->last_locale);
        }

        $request->session()->put(InactivityReason::SESSION_KEY, ['user_id' => $user->id, 'reason' => $reason]);

        return Inertia::render('Feedback/InactivityReason', [
            'reason' => $reason,
            'recorded' => false,
        ]);
    }

    /** Sent by that page on load, with the session's CSRF token. */
    public function store(Request $request): RedirectResponse|Response
    {
        $pending = $request->session()->pull(InactivityReason::SESSION_KEY);
        $user = is_array($pending) ? User::find($pending['user_id'] ?? null) : null;
        $reason = is_array($pending) ? (string) ($pending['reason'] ?? '') : '';

        if (! $user || ! InactivityReason::record($user, $reason)) {
            return redirect('/');
        }

        if ($user->last_locale) {
            app()->setLocale($user->last_locale);
        }

        return Inertia::render('Feedback/InactivityReason', [
            'reason' => $reason,
            'recorded' => true,
        ]);
    }
}
