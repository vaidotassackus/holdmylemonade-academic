<?php

namespace App\Services;

use App\Models\Family;
use App\Models\User;

/**
 * Saves the family's streak bonus rule and records the change in the
 * activity feed. Shared by the web settings page and the native app.
 */
class StreakBonusSettings
{
    public function __construct(private FamilyActivityLogger $activityLogger) {}

    /**
     * @param  array{enabled: bool, type: string, value: int}  $rule
     */
    public function update(User $actor, Family $family, array $rule): void
    {
        $before = [
            'enabled' => (bool) $family->streak_bonus_enabled,
            'type' => $family->streak_bonus_type ?? 'percent',
            'value' => (int) ($family->streak_bonus_value ?? 10),
        ];
        $current = [
            'enabled' => (bool) $rule['enabled'],
            'type' => $rule['type'],
            'value' => (int) $rule['value'],
        ];

        $family->update([
            'streak_bonus_enabled' => $current['enabled'],
            'streak_bonus_type' => $current['type'],
            'streak_bonus_value' => $current['value'],
            'streak_bonus_milestone' => 7,
        ]);

        if ($before === $current) {
            return;
        }

        $action = match (true) {
            ! $before['enabled'] && $current['enabled'] => 'enabled',
            $before['enabled'] && ! $current['enabled'] => 'disabled',
            default => 'updated',
        };

        $this->activityLogger->recordSettingChange($actor, 'streak_bonus', $action, [
            'bonus_type' => $current['type'],
            'bonus_value' => $current['value'],
        ]);
    }
}
