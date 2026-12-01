<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserInsightState extends Model
{
    protected $fillable = [
        'user_id',
        'insight_id',
        'status',
        'hidden_until',
        'dismissed_at',
        'acted_at',
    ];

    protected function casts(): array
    {
        return [
            'hidden_until' => 'datetime',
            'dismissed_at' => 'datetime',
            'acted_at' => 'datetime',
        ];
    }
}
