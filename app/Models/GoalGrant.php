<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GoalGrant extends Model
{
    use HasFactory;

    protected $fillable = [
        'goal_id',
        'granted_by',
        'amount',
    ];

    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }

    public function grantedBy()
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
