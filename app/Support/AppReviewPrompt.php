<?php

namespace App\Support;

use App\Models\Goal;
use App\Models\User;

/**
 * When a parent is asked to rate the app: once, and only after the family
 * has really used it. The web shares the answer with the old app's pages;
 * the native apps get it with the dashboard.
 */
class AppReviewPrompt
{
    /** Completed goals a family needs before we ask for a rating. */
    public const MIN_COMPLETED_GOALS = 3;

    /**
     * Asking after a single completed goal invites a rating for something
     * the family has not really used yet, which is worse than not asking.
     */
    public static function earnedBy(User $user): bool
    {
        if (! $user->family_id) {
            return false;
        }

        return Goal::query()
            ->where('family_id', $user->family_id)
            ->where('status', Goal::STATUS_COMPLETED)
            ->count() >= self::MIN_COMPLETED_GOALS;
    }

    /** A parent past the first steps, never asked before, whose family has earned the ask. */
    public static function dueFor(User $user): bool
    {
        return $user->role === 'parent'
            && $user->app_review_prompt_shown_at === null
            && ! $user->needsOnboarding()
            && self::earnedBy($user);
    }
}
