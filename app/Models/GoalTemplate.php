<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoalTemplate extends Model
{
    protected $fillable = [
        'family_id',
        'created_by',
        'title',
        'description',
        'target_lemo',
        'is_shared',
    ];
}
