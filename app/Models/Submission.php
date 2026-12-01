<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Submission extends Model
{
    protected $fillable = [
        'goal_occurrence_id', 'child_id', 'note', 'evidence_path', 'status', 'submitted_at', 'approved_at', 'approved_by', 'rejection_reason',
    ];

    protected $hidden = ['evidence_path'];

    protected $appends = ['evidence_url'];

    public function getEvidenceUrlAttribute(): ?string
    {
        return \App\Support\PrivateMedia::url($this->evidence_path);
    }

    protected $casts = [
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(GoalOccurrence::class, 'goal_occurrence_id');
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(User::class, 'child_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
