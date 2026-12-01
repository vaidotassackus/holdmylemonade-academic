<?php

namespace App\Models;

use App\Models\Concerns\ExcludesDemoFamilies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Award extends Model
{
    use ExcludesDemoFamilies, HasFactory;

    protected $fillable = [
        'family_id',
        'title',
        'description',
        'price_lemo',
        'image',
        'created_by',
        'infinity_award_id',
    ];

    protected $casts = [
        'price_lemo' => 'integer',
        'consumed_at' => 'datetime',
    ];

    public function redemptions()
    {
        return $this->hasMany(AwardRedemption::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function infinityAward()
    {
        return $this->belongsTo(InfinityAward::class);
    }

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'award_recipients', 'award_id', 'child_id')
            ->withTimestamps();
    }

    public function scopeAvailableToChild(Builder $query, int $childId): Builder
    {
        return $query->where(function (Builder $query) use ($childId) {
            $query
                ->whereDoesntHave('recipients')
                ->orWhereHas('recipients', fn (Builder $query) => $query->whereKey($childId));
        });
    }

    public function isAvailableToChild(int $childId): bool
    {
        if ($this->relationLoaded('recipients')) {
            return $this->recipients->isEmpty() || $this->recipients->contains('id', $childId);
        }

        return ! $this->recipients()->exists()
            || $this->recipients()->whereKey($childId)->exists();
    }
}
