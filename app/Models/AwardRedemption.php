<?php

namespace App\Models;

use App\Models\Concerns\ExcludesDemoFamilies;
use Illuminate\Database\Eloquent\Model;

class AwardRedemption extends Model
{
    use ExcludesDemoFamilies;

    protected $table = 'award_redemptions';

    protected $fillable = [
        'award_id',
        'child_id',
        'family_id',
        'status',
        'rejection_reason_code',
        'rejection_reason',
        'award_title',
        'award_description',
        'award_price_lemo',
        'award_image',
        'award_created_by',
        'award_infinity_award_id',
    ];

    protected $casts = [
        'award_price_lemo' => 'integer',
    ];

    public function award()
    {
        return $this->belongsTo(Award::class);
    }

    public function child()
    {
        return $this->belongsTo(User::class, 'child_id');
    }
}
