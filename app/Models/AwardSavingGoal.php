<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AwardSavingGoal extends Model
{
    use HasFactory;

    protected $fillable = [
        'family_id',
        'child_id',
        'award_id',
    ];

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function child()
    {
        return $this->belongsTo(User::class, 'child_id');
    }

    public function award()
    {
        return $this->belongsTo(Award::class);
    }
}
