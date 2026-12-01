<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AwardSuggestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'family_id',
        'child_id',
        'title',
        'description',
        'price_lemo',
        'image',
        'status',
        'rejection_reason_code',
        'rejection_reason',
        'created_award_id',
    ];

    protected $casts = [
        'price_lemo' => 'integer',
    ];

    public function child()
    {
        return $this->belongsTo(User::class, 'child_id');
    }

    public function createdAward()
    {
        return $this->belongsTo(Award::class, 'created_award_id');
    }
}
