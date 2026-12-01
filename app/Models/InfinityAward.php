<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InfinityAward extends Model
{
    protected $fillable = [
        'family_id',
        'created_by',
        'title',
        'description',
        'price_lemo',
        'image',
        'is_active',
        'last_generated_at',
    ];

    protected function casts(): array
    {
        return [
            'price_lemo' => 'integer',
            'is_active' => 'boolean',
            'last_generated_at' => 'datetime',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function awards(): HasMany
    {
        return $this->hasMany(Award::class, 'infinity_award_id');
    }
}
