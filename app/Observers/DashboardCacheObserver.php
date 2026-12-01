<?php

namespace App\Observers;

use App\Models\Family;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\DashboardCache;
use Illuminate\Database\Eloquent\Model;

class DashboardCacheObserver
{
    public function saved(Model $model): void
    {
        if ($model instanceof User && ! $model->wasRecentlyCreated
            && ! $model->wasChanged(['family_id', 'name', 'role', 'avatar_path', 'timezone', 'last_locale'])) {
            return;
        }

        $this->invalidate($model);
    }

    public function deleted(Model $model): void
    {
        $this->invalidate($model);
    }

    private function invalidate(Model $model): void
    {
        $familyId = $model instanceof Family ? $model->id : $model->family_id;
        if ($model instanceof WalletTransaction) {
            $familyId = $model->user?->family_id;
        }
        $oldFamilyId = $model->getOriginal('family_id');
        // Invalidate after commit, so another request cannot cache uncommitted state.
        $model->getConnection()->afterCommit(function () use ($familyId, $oldFamilyId): void {
            foreach (array_unique([$familyId, $oldFamilyId]) as $id) {
                app(DashboardCache::class)->invalidate((int) $id);
            }
        });
    }
}
