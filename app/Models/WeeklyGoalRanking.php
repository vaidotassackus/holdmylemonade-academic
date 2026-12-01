<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyGoalRanking extends Model
{
    protected $fillable = [
        'week_start_date',
        'week_end_date',
        'user_id',
        'family_id',
        'completed_goals_count',
        'rank',
        'participants_count',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'week_start_date' => 'date',
            'week_end_date' => 'date',
            'completed_goals_count' => 'integer',
            'rank' => 'integer',
            'participants_count' => 'integer',
            'generated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }
}
