<?php

namespace App\Support;

use App\Models\Award;
use App\Models\AwardSavingGoal;
use Illuminate\Support\Collection;

class AwardSavingGoalPresenter
{
    public static function fromGoal(?AwardSavingGoal $goal, int $balance = 0): ?array
    {
        if (
            ! $goal
            || ! $goal->award
            || ! self::awardIsAvailable(
                $goal->award,
                (int) $goal->family_id,
                (int) $goal->child_id,
            )
        ) {
            return null;
        }

        $award = $goal->award;
        $price = max(0, (int) ($award->price_lemo ?? 0));
        $balance = max(0, $balance);
        $remaining = max(0, $price - $balance);
        $progress = $price > 0 ? (int) round(min(100, ($balance / $price) * 100)) : 100;

        return [
            'id' => (int) $goal->id,
            'award_id' => (int) $award->id,
            'title' => (string) ($award->title ?? ''),
            'description' => $award->description,
            'price_lemo' => $price,
            'balance' => $balance,
            'remaining_lemo' => $remaining,
            'progress' => $progress,
            'can_redeem' => $price > 0 && $balance >= $price,
            'updated_at' => optional($goal->updated_at)->toISOString(),
        ];
    }

    public static function attachToKidRows(int $familyId, iterable $kids): Collection
    {
        $rows = collect($kids);
        $kidIds = $rows
            ->pluck('id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values();

        if ($kidIds->isEmpty()) {
            return $rows->map(fn ($kid) => array_merge((array) $kid, ['saving_goal' => null]));
        }

        $goals = AwardSavingGoal::query()
            ->with('award')
            ->where('family_id', $familyId)
            ->whereIn('child_id', $kidIds)
            ->get()
            ->keyBy('child_id');

        return $rows->map(function ($kid) use ($goals) {
            $row = (array) $kid;
            $childId = (int) ($row['id'] ?? 0);
            $balance = (int) ($row['balance'] ?? 0);

            $row['saving_goal'] = self::fromGoal($goals->get($childId), $balance);

            return $row;
        });
    }

    public static function awardIsAvailable(?Award $award, int $familyId, ?int $childId = null): bool
    {
        if (! $award || (int) $award->family_id !== $familyId) {
            return false;
        }

        if ($childId && ! $award->isAvailableToChild($childId)) {
            return false;
        }

        if (! empty($award->consumed_at)) {
            return false;
        }

        return true;
    }
}
