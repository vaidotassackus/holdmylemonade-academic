<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoalOccurrence extends Model
{
    protected $fillable = ['goal_id', 'due_date', 'status', 'points_awarded'];

    protected $casts = ['due_date' => 'date'];

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function submission(): HasOne
    {
        return $this->hasOne(Submission::class);
    }
}
