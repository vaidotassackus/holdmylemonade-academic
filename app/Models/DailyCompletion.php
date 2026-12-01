<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyCompletion extends Model
{
    protected $fillable = [
        'user_id',
        'completion_date',
        'goals_completed',
        'momentum_reached_at',
        'parent_notified_at',
    ];

    protected $casts = [
        'completion_date' => 'date',
        'goals_completed' => 'integer',
        'momentum_reached_at' => 'datetime',
        'parent_notified_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
