<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AwardTemplate extends Model
{
    use HasFactory;

    protected $table = 'award_templates';

    protected $fillable = [
        'family_id',
        'title',
        'description',
        'price_lemo',
    ];

    protected $casts = [
        'price_lemo' => 'integer',
    ];

    public function familyOwner()
    {
        // pas tave family_id rodo į pagrindinį tėvą (users.id)
        return $this->belongsTo(User::class, 'family_id');
    }
}
