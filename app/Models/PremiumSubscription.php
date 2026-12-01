<?php

namespace App\Models;

use App\Models\Concerns\ExcludesDemoFamilies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PremiumSubscription extends Model
{
    use ExcludesDemoFamilies, HasFactory;

    protected $fillable = [
        'family_id',
        'provider',
        'provider_subscription_id',
        'plan_name',
        'status',
        'started_at',
        'ends_at',
        'trial_ends_at',
        'canceled_at',
        'admin_notification_sent_at',
        'admin_cancellation_notification_sent_at',
        'admin_ended_notification_sent_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ends_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'canceled_at' => 'datetime',
            'admin_notification_sent_at' => 'datetime',
            'admin_cancellation_notification_sent_at' => 'datetime',
            'admin_ended_notification_sent_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function family()
    {
        return $this->belongsTo(Family::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereIn('status', ['active', 'trialing'])
            ->where(function (Builder $query) {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->where(function (Builder $query) {
                $query->whereNull('trial_ends_at')
                    ->orWhere('trial_ends_at', '>', now());
            });
    }
}
