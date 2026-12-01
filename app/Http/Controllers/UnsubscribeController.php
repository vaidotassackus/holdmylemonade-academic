<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FamilyActivityLogger;
use Illuminate\Http\Request;

class UnsubscribeController extends Controller
{
    public function __invoke(Request $request, User $user, FamilyActivityLogger $activityLogger)
    {
        if (! $request->hasValidSignature()) {
            abort(403);
        }

        if ($user->last_locale) {
            app()->setLocale($user->last_locale);
        }

        $before = $user->notification_prefs;
        $after = array_fill_keys(array_keys(User::NOTIFICATION_DEFAULTS), false);

        $user->update(['notification_prefs' => $after]);
        $activityLogger->recordNotificationChanges($user, $before, $after);

        return redirect('/')
            ->with('success', __('mail.unsubscribe.success'));
    }
}
