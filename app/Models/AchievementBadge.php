<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AchievementBadge extends Model
{
    protected $fillable = [
        'user_id',
        'badge_type',
        'badge_tier',
        'threshold',
        'earned_at',
    ];

    protected $casts = [
        'badge_tier' => 'integer',
        'threshold' => 'integer',
        'earned_at' => 'datetime',
    ];

    // Badge types
    public const TYPE_LEMO_EARNED = 'lemo_earned';

    public const TYPE_GOALS_COMPLETED = 'goals_completed';

    public const TYPE_AWARDS_REDEEMED = 'awards_redeemed';

    public const TYPE_PERFECT_WEEK = 'perfect_week';

    public const TYPE_WEEKLY_STREAK = 'weekly_streak';

    public const TYPE_FIRST_GOAL = 'first_goal';

    public const TYPE_FIRST_AWARD = 'first_award';

    public const TYPE_UNSTOPPABLE = 'unstoppable';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('badge_type', '!=', self::TYPE_PERFECT_WEEK);
    }

    /**
     * Get the badge icon based on type and tier.
     */
    public function getIconAttribute(): string
    {
        $icons = [
            self::TYPE_LEMO_EARNED => ['🍋', '🏆', '👑', '💎'],
            self::TYPE_GOALS_COMPLETED => ['⭐', '🌟', '✨', '🎯'],
            self::TYPE_AWARDS_REDEEMED => ['🎁', '🎀', '🎊', '🏅'],
            self::TYPE_PERFECT_WEEK => ['📅', '🗓️', '💪', '🔥'],
            self::TYPE_WEEKLY_STREAK => ['📅', '🗓️', '💪', '🔥', '🏆'],
            self::TYPE_FIRST_GOAL => ['🎉'],
            self::TYPE_FIRST_AWARD => ['🛍️'],
            self::TYPE_UNSTOPPABLE => ['⚡'],
        ];

        $typeIcons = $icons[$this->badge_type] ?? ['🏅'];
        $tierIndex = min($this->badge_tier - 1, count($typeIcons) - 1);

        return $typeIcons[$tierIndex];
    }
}
