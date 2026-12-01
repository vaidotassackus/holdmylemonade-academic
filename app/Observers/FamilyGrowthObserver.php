<?php

namespace App\Observers;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Services\FamilyGrowthRecorder;
use Illuminate\Database\Eloquent\Model;

class FamilyGrowthObserver
{
    private static bool $onboardingFirstWin = false;

    public function __construct(private FamilyGrowthRecorder $recorder) {}

    /**
     * The goal a parent ticks off with the child in the last onboarding step is a guided
     * step, not a sign that the family uses the app. Completions inside the callback are
     * recorded as onboarding_first_win, so activation and return rates keep their meaning.
     */
    public static function asOnboardingFirstWin(callable $callback): mixed
    {
        self::$onboardingFirstWin = true;
        try {
            return $callback();
        } finally {
            self::$onboardingFirstWin = false;
        }
    }

    public function created(Model $model): void
    {
        $this->captureRegistration($model);
        $event = match (true) {
            $model instanceof Family => 'family_registered',
            $model instanceof User && $model->role === 'kid' => 'child_created',
            $model instanceof Goal => 'goal_created',
            $model instanceof Award => 'award_created',
            $model instanceof AwardRedemption => 'reward_requested',
            default => null,
        };
        if ($event) {
            $this->record($model, $event, $model->created_at ?? now());
        }
        if ($model instanceof Goal && $model->status === 'completed' && $model->completed_at) {
            $this->record($model, 'goal_completed', $model->completed_at);
        }
    }

    public function updated(Model $model): void
    {
        if ($model instanceof User && $model->wasChanged('family_id')) {
            $this->captureRegistration($model);
            if ($model->role === 'kid' && $model->family_id) {
                $this->record($model, 'child_created', now());
            }
        }
        if ($model instanceof User && $model->role === 'parent') {
            foreach (['onboarding_completed_at' => 'onboarding_completed', 'onboarding_skipped_at' => 'onboarding_skipped'] as $column => $event) {
                if ($model->wasChanged($column) && $model->getOriginal($column) === null && $model->{$column}) {
                    $this->record($model, $event, $model->{$column});
                }
            }
        }
        if ($model instanceof Goal && $model->wasChanged('status')) {
            if ($model->status === 'completed') {
                $this->record($model, self::$onboardingFirstWin ? 'onboarding_first_win' : 'goal_completed', $model->completed_at ?? now());
            } elseif ($model->getOriginal('status') === 'completed') {
                $this->record($model, 'goal_reopened', now());
            }
        }
        if ($model instanceof AwardRedemption && $model->wasChanged('status') && in_array($model->status, ['approved', 'delivered'], true)) {
            $this->record($model, 'reward_'.$model->status, now());
        }
    }

    public function deleting(Model $model): void
    {
        if ($model instanceof Goal) {
            $this->record($model, 'goal_deleted', now());
        }
    }

    private function captureRegistration(Model $model): void
    {
        if (! $model instanceof User || ! $model->family_id) {
            return;
        }
        // Several signup paths insert families through the query builder, bypassing model observers.
        $family = Family::find($model->family_id);
        if ($family && $family->created_at && $family->created_at->greaterThanOrEqualTo(now()->subMinutes(5))) {
            $this->record($family, 'family_registered', $family->created_at);
        }
    }

    private function record(Model $model, string $event, $at): void
    {
        $familyId = $model instanceof Family ? $model->id : $model->family_id;
        if ($familyId) {
            $this->recorder->record((int) $familyId, $event, strtolower(class_basename($model)), (int) $model->id, $at);
        }
    }
}
