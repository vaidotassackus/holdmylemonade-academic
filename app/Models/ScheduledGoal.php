<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledGoal extends Model
{
    protected $fillable = [
        'family_id',
        'user_id',
        'child_id',
        'title',
        'description',
        'target_lemo',
        'frequency',
        'day_of_week',
        'day_of_month',
        'is_active',
        'last_generated_at',
        'next_generation_date',
    ];

    protected function casts(): array
    {
        return [
            'target_lemo' => 'integer',
            'day_of_week' => 'integer',
            'day_of_month' => 'integer',
            'is_active' => 'boolean',
            'last_generated_at' => 'datetime',
            'next_generation_date' => 'date',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(User::class, 'child_id');
    }
}
