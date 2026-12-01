<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StreakBadge extends Model
{
    protected $fillable = [
        'user_id',
        'badge_type',
        'badge_value',
        'earned_at',
    ];

    protected $casts = [
        'badge_value' => 'integer',
        'earned_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
