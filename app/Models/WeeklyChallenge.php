<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeeklyChallenge extends Model
{
    protected $table = 'weekly_challenges';

    protected $fillable = [
        'family_id',
        'created_by',
        'type',
        'title',
        'target_count',
        'reward_per_kid',
        'start_date',
        'end_date',
        'status',
        'completed_at',
        'rewarded_at',
    ];

    protected $casts = [
        'target_count' => 'integer',
        'reward_per_kid' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'completed_at' => 'datetime',
        'rewarded_at' => 'datetime',
    ];
}
