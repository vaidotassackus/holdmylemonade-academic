<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Live Activity that is showing on someone's lock screen: the token the
 * server needs to update or end it.
 */
class LiveActivityToken extends Model
{
    public const ACTIVITY_STREAK = 'streak';

    protected $fillable = [
        'user_device_token_id',
        'activity',
        'subject_user_id',
        'token',
    ];

    public function deviceToken(): BelongsTo
    {
        return $this->belongsTo(UserDeviceToken::class, 'user_device_token_id');
    }

    /**
     * The kid whose streak a parent's phone is counting down. Null when
     * the phone shows its owner's own streak.
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }
}
