<?php

namespace App\Policies;

use App\Models\Goal;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class GoalPolicy
{
    use HandlesAuthorization;

    /**
     * Kurti gali TĖVAS arba VAIKAS, jei turi family_id.
     */
    public function create(User $user): bool
    {
        return in_array($user->role, ['parent', 'kid'], true)
            && ! empty($user->family_id);
    }

    /**
     * Matyti: tėvai iš tos pačios šeimos arba vaikas-savininkas.
     */
    public function view(User $user, Goal $goal): bool
    {
        return $user->family_id === $goal->family_id
            && ($user->role === 'parent' || $user->id === $goal->child_id);
    }

    /**
     * Redaguoti gali:
     * - Tėvas iš tos pačios šeimos, jei NE completed
     * - Vaikas-savininkas, kai statusas pending
     */
    public function update(User $user, Goal $goal): bool
    {
        if ($user->role === 'parent' && $user->family_id === $goal->family_id) {
            return $goal->status !== Goal::STATUS_COMPLETED;
        }
        if ($user->role === 'kid' && $goal->child_id === $user->id && $user->family_id === $goal->family_id) {
            return $goal->status === Goal::STATUS_PENDING;
        }

        return false;
    }

    /**
     * Patvirtinti gali tik tėvas iš tos pačios šeimos.
     */
    public function approve(User $user, Goal $goal): bool
    {
        return $user->role === 'parent' && $user->family_id === $goal->family_id;
    }

    /**
     * Grant/complete: tėvas tos pačios šeimos arba vaikas-savininkas.
     */
    public function complete(User $user, Goal $goal): bool
    {
        if ($user->role === 'parent' && $user->family_id === $goal->family_id) {
            return true;
        }

        return $user->role === 'kid'
            && $goal->child_id === $user->id
            && $user->family_id === $goal->family_id;
    }

    /**
     * Trinti: tik vaikas-savininkas (pending arba completed).
     * (Tik patikslinimui: faktinė trynimo logika tikrinama kontroleryje.)
     */
    public function delete(User $user, Goal $goal): bool
    {
        return $user->role === 'kid'
            && $goal->child_id === $user->id
            && $user->family_id === $goal->family_id
            && in_array($goal->status, [Goal::STATUS_PENDING, Goal::STATUS_COMPLETED], true);
    }
}
