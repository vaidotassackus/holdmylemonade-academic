<?php

namespace App\Services;

use App\Models\Award;
use App\Models\Goal;
use App\Models\User;

class FamilyStartProgressService
{
    public function continuationFor(User $user): ?array
    {
        if (! $user->needsOnboarding() || ! $user->family_id) {
            return null;
        }

        $child = User::query()
            ->where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->latest('id')
            ->first(['id', 'name']);

        if (! $child) {
            return $this->continuation('child', 0);
        }

        $goal = Goal::query()
            ->where('family_id', $user->family_id)
            ->where('created_by', $user->id)
            ->latest('id')
            ->first(['id', 'child_id', 'title']);

        if (! $goal) {
            return $this->continuation('goal', 1, $child->name);
        }

        $goalChildName = User::query()
            ->whereKey($goal->child_id)
            ->where('family_id', $user->family_id)
            ->value('name') ?: $child->name;

        $hasAward = Award::query()
            ->where('family_id', $user->family_id)
            ->where('created_by', $user->id)
            ->exists();

        if (! $hasAward) {
            return $this->continuation('award', 2, $goalChildName);
        }

        return null;
    }

    private function continuation(string $step, int $completed, ?string $childName = null): array
    {
        return [
            'step' => $step,
            'completed' => $completed,
            'total' => 3,
            'child_name' => $childName,
            'href' => '/onboarding?resume=1&from=dashboard',
        ];
    }
}
