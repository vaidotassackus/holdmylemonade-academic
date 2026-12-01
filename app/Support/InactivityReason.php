<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

/**
 * One-click "what got in the way?" answers from the re-engagement email.
 *
 * Only a fixed reason code is kept, never free text. Opening the link only
 * shows a page; the answer is stored when that page posts it, so a mail
 * scanner that follows every link in the email does not answer for the parent.
 */
class InactivityReason
{
    public const REASONS = ['no_time', 'kid_lost_interest', 'hard_to_start', 'not_what_we_need'];

    public const SOURCE = 'reengagement_email';

    public const SESSION_KEY = 'inactivity_reason_pending';

    /** Signed links stay valid long enough for a parent who reads mail late. */
    public const LINK_DAYS = 21;

    public static function url(User $user, string $reason): string
    {
        return URL::temporarySignedRoute('feedback.inactivity.show', now()->addDays(self::LINK_DAYS), [
            'user' => $user->id,
            'reason' => $reason,
        ]);
    }

    public static function record(User $user, string $reason): bool
    {
        if (! in_array($reason, self::REASONS, true) || $user->role !== 'parent' || ! $user->family_id
            || ! Schema::hasTable('inactivity_reasons')) {
            return false;
        }

        // A parent who clicks again changes the answer instead of adding a second one.
        DB::table('inactivity_reasons')->updateOrInsert(
            ['user_id' => $user->id, 'source' => self::SOURCE],
            [
                'family_id' => $user->family_id,
                'reason' => $reason,
                'answered_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );

        return true;
    }
}
