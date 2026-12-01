<?php

namespace App\Services;

use App\Models\AchievementBadge;
use App\Models\DailyCompletion;
use App\Models\Goal;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

class DailyGoalMomentumService
{
    public const GOALS_REQUIRED = 3;

    public const PARENT_PUSH_COOLDOWN_DAYS = 7;

    public function shouldCountGoal(Goal $goal): bool
    {
        return ! WalletTransaction::query()
            ->where('user_id', $goal->child_id)
            ->where('meta->goal_id', (int) $goal->id)
            ->where('meta->type', 'goal_completion_reversal')
            ->exists();
    }

    public function record(User $child, array $streakData): ?array
    {
        $completionDate = (string) ($streakData['completion_date'] ?? '');
        $goalsCompleted = (int) ($streakData['goals_completed_today'] ?? 0);

        if ($child->role !== 'kid' || $completionDate === '' || $goalsCompleted !== self::GOALS_REQUIRED) {
            return null;
        }

        return DB::transaction(function () use ($child, $completionDate, $goalsCompleted): ?array {
            $daily = DailyCompletion::query()
                ->where('user_id', $child->id)
                ->whereDate('completion_date', $completionDate)
                ->lockForUpdate()
                ->first();

            if (! $daily || $daily->momentum_reached_at) {
                return null;
            }

            $daily->forceFill(['momentum_reached_at' => now()])->save();

            $badge = AchievementBadge::query()->firstOrCreate(
                [
                    'user_id' => $child->id,
                    'badge_type' => AchievementBadge::TYPE_UNSTOPPABLE,
                    'badge_tier' => 1,
                ],
                [
                    'threshold' => self::GOALS_REQUIRED,
                    'earned_at' => now(),
                ],
            );

            $parentPushDue = ! DailyCompletion::query()
                ->where('user_id', $child->id)
                ->whereNotNull('parent_notified_at')
                ->where('parent_notified_at', '>', now()->subDays(self::PARENT_PUSH_COOLDOWN_DAYS))
                ->exists();

            return [
                'reached' => true,
                'goals_completed' => $goalsCompleted,
                'completion_date' => $completionDate,
                'badge_earned' => $badge->wasRecentlyCreated,
                'badge' => $badge,
                'parent_push_due' => $parentPushDue,
            ];
        });
    }

    public function markParentNotified(User $child, string $completionDate): void
    {
        DailyCompletion::query()
            ->where('user_id', $child->id)
            ->whereDate('completion_date', $completionDate)
            ->update(['parent_notified_at' => now()]);
    }
}
