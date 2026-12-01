<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\WalletTransaction;

class FamilyMilestoneService
{
    public function hasCompletedGoal(int $familyId): bool
    {
        if (
            Goal::query()
                ->where('family_id', $familyId)
                ->where('status', Goal::STATUS_COMPLETED)
                ->exists()
        ) {
            return true;
        }

        return WalletTransaction::query()
            ->where('amount', '>', 0)
            ->where('meta->type', 'goal_completion')
            ->whereHas('user', fn ($query) => $query->where('family_id', $familyId))
            ->exists();
    }
}
