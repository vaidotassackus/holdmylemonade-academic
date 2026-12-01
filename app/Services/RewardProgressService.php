<?php

namespace App\Services;

use App\Models\Award;
use App\Models\AwardSavingGoal;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\AvatarManager;
use App\Support\AwardSavingGoalPresenter;

class RewardProgressService
{
    /**
     * How close each child in the family is to the reward they are saving for.
     *
     * Extracted from the dashboard so scheduled work can read the same numbers the
     * screen shows, instead of a second implementation that could drift from it.
     *
     * A parent sees every child; a child sees only themselves.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forUser(User $user): array
    {
        $awardsQuery = Award::query()
            ->where('family_id', $user->family_id)
            ->orderBy('price_lemo')
            ->orderBy('id');

        $awardsQuery->whereNull('consumed_at');

        $kids = User::query()
            ->where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->when($user->role === 'kid', fn ($query) => $query->whereKey($user->id))
            ->orderBy('name')
            ->get(['id', 'name', 'avatar_path']);

        if ($kids->isEmpty()) {
            return [];
        }
        $savingGoals = AwardSavingGoal::query()->with('award.recipients:id')
            ->where('family_id', $user->family_id)->whereIn('child_id', $kids->modelKeys())
            ->get()->keyBy('child_id');
        $balances = WalletTransaction::query()->whereIn('user_id', $kids->modelKeys())
            ->select('user_id')->selectRaw('SUM(amount) AS balance')->groupBy('user_id')->pluck('balance', 'user_id');
        $fallbackAwards = null;
        $progresses = [];

        foreach ($kids as $kid) {
            $savingGoal = $savingGoals->get($kid->id);
            $award = $savingGoal?->award;
            $selectedAwardId = (int) ($savingGoal?->award_id ?? 0);

            if (! AwardSavingGoalPresenter::awardIsAvailable(
                $award,
                (int) $user->family_id,
                (int) $kid->id,
            )) {
                $fallbackAwards ??= $awardsQuery->with('recipients:id')
                    ->get(['id', 'family_id', 'title', 'price_lemo', 'consumed_at']);
                $award = $fallbackAwards->first(fn (Award $candidate) => $candidate->isAvailableToChild((int) $kid->id));
            }

            if (! $award) {
                continue;
            }

            $price = max(1, (int) $award->price_lemo);
            $balance = max(0, (int) ($balances[$kid->id] ?? 0));
            $remaining = max(0, $price - $balance);
            $progress = min(100, (int) round(($balance / $price) * 100));

            $progresses[] = [
                'award_id' => (int) $award->id,
                'child_id' => (int) $kid->id,
                'child_name' => $kid->name,
                'child_avatar_url' => AvatarManager::url($kid->avatar_path),
                'award_title' => $award->title,
                'balance' => $balance,
                'price_lemo' => $price,
                'remaining_lemo' => $remaining,
                'progress' => $progress,
                'can_redeem' => $remaining === 0,
                'is_saving_goal' => $selectedAwardId > 0 && (int) $award->id === $selectedAwardId,
            ];
        }

        return $progresses;
    }
}
