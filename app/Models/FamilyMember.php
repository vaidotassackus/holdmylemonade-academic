<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FamilyMember extends Model
{
    use HasFactory;

    public const ROLES = ['father', 'mother', 'guardian', 'other'];

    protected $fillable = [
        'family_id', 'user_id', 'role_in_family', 'is_primary',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
