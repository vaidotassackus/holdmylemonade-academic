<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Referral extends Model
{
    use HasFactory;

    protected $fillable = [
        'referrer_family_id',
        'referred_family_id',
        'referral_code',
        'status',
        'rewarded_at',
    ];

    protected $casts = [
        'rewarded_at' => 'datetime',
    ];

    public function referrerFamily()
    {
        return $this->belongsTo(Family::class, 'referrer_family_id');
    }

    public function referredFamily()
    {
        return $this->belongsTo(Family::class, 'referred_family_id');
    }
}
