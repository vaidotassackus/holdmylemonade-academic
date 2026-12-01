<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AchievementService;
use App\Services\StreakService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StreakController extends Controller
{
    public function __construct(
        protected StreakService $streakService,
        protected AchievementService $achievementService
    ) {}

    /**
     * Get streak data for the current user
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || $user->role !== 'kid') {
            return response()->json([
                'current_streak' => 0,
                'longest_streak' => 0,
                'badges' => [],
                'weekly_streak' => [],
            ]);
        }

        $data = $this->streakService->getStreakData($user);

        return response()->json($data);
    }

    /**
     * Get all badges for the current user
     */
    public function badges(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || $user->role !== 'kid') {
            return response()->json(['badges' => []]);
        }

        $badges = $this->streakService->getBadgesForUser($user);

        return response()->json(['badges' => $badges]);
    }

    /**
     * Get streaks for all kids in the family
     */
    public function family(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->family_id) {
            return response()->json(['streaks' => []]);
        }

        // Get all kids in the family (load full model for timezone calculations)
        $kids = \App\Models\User::where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->get();

        $streaks = [];
        foreach ($kids as $kid) {
            $data = $this->streakService->getStreakData($kid);
            $streaks[$kid->id] = [
                'current_streak' => $data['current_streak'],
                'longest_streak' => $data['longest_streak'],
                'completed_today' => $data['completed_today'],
                'freeze_min_streak' => $data['freeze_min_streak'] ?? 5,
                'freeze_limit' => $data['freeze_limit'] ?? 1,
                'freeze_used_this_week' => $data['freeze_used_this_week'] ?? 0,
                'freeze_remaining_this_week' => $data['freeze_remaining_this_week'] ?? 0,
                'freeze_week_starts_on' => $data['freeze_week_starts_on'] ?? null,
                'freeze_resets_at' => $data['freeze_resets_at'] ?? null,
                // Deprecated aliases for older mobile clients.
                'freeze_used_this_month' => $data['freeze_used_this_month'] ?? 0,
                'freeze_remaining_this_month' => $data['freeze_remaining_this_month'] ?? 0,
                'freeze_unlocked' => $data['freeze_unlocked'] ?? false,
                'weekly_streak' => $data['weekly_streak'] ?? [],
            ];
        }

        return response()->json(['streaks' => $streaks]);
    }

    /**
     * Get all badges (streak + achievement) for the current user
     */
    public function allBadges(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || $user->role !== 'kid') {
            return response()->json([
                'streak_badges' => [],
                'achievement_badges' => [],
                'progress' => [],
            ]);
        }

        $this->achievementService->backfillWeeklyStreakBadges($user);

        $streakBadges = $this->streakService->getBadgesForUser($user);
        $achievementBadges = $this->achievementService->getBadgesForUser($user);
        $progress = $this->achievementService->getBadgeProgress($user);

        return response()->json([
            'streak_badges' => $streakBadges,
            'achievement_badges' => $achievementBadges,
            'progress' => $progress,
        ]);
    }
}
