<?php

namespace App\Observers;

use App\Models\Goal;
use App\Services\AchievementService;
use App\Services\DailyGoalMomentumService;
use App\Services\StreakService;

class GoalObserver
{
    public function __construct(
        protected StreakService $streakService,
        protected AchievementService $achievementService,
        protected DailyGoalMomentumService $dailyGoalMomentumService,
    ) {}

    /**
     * Handle the Goal "updated" event.
     */
    public function updated(Goal $goal): void
    {
        // Check if goal just became completed
        if ($goal->wasChanged('status') && $goal->status === Goal::STATUS_COMPLETED) {
            $child = $goal->child;

            if ($child && $child->role === 'kid') {
                $completionDate = $goal->completed_at ?? now();
                $streakData = $this->streakService->recordCompletion(
                    $child,
                    $completionDate,
                    $this->dailyGoalMomentumService->shouldCountGoal($goal),
                );

                // Check achievement badges
                $newAchievements = $this->achievementService->checkAllBadges($child);
                $dailyMomentum = $this->dailyGoalMomentumService->record($child, $streakData);

                if ($dailyMomentum && $dailyMomentum['badge_earned']) {
                    $newAchievements[] = $dailyMomentum['badge'];
                }

                // Combine streak badges and achievement badges
                $allNewBadges = [
                    'streak' => $streakData['new_badges'] ?? [],
                    'achievement' => $newAchievements,
                ];

                // Store new badges in session for the controller to access
                if (! empty($allNewBadges['streak']) || ! empty($allNewBadges['achievement'])) {
                    session()->put('new_badges_earned', $allNewBadges);
                }

                if ($dailyMomentum) {
                    session()->put('daily_goal_momentum', $dailyMomentum);
                }
            }
        }
    }
}
