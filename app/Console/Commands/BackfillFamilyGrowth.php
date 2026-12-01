<?php

namespace App\Console\Commands;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\Goal;
use App\Models\Submission;
use App\Models\User;
use App\Services\FamilyGrowthRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillFamilyGrowth extends Command
{
    protected $signature = 'growth:backfill';

    protected $description = 'Idempotently import surviving records as historical growth evidence (does not send messages)';

    public function handle(FamilyGrowthRecorder $recorder): int
    {
        $inserted = 0;
        foreach ([Family::class, User::class, Goal::class, Award::class, AwardRedemption::class] as $class) {
            $class::query()->chunkById(500, function ($models) use ($recorder, &$inserted) {
                $rows = [];
                foreach ($models as $model) {
                    $familyId = $model instanceof Family ? $model->id : $model->family_id;
                    if (! $familyId) {
                        continue;
                    }
                    $type = strtolower(class_basename($model));
                    $add = function ($event, $at) use (&$rows, $recorder, $familyId, $model, $type) {
                        if ($at) {
                            $rows[] = $recorder->attributes($familyId, $event, $type, $model->id, $at, 'historical');
                        }
                    };
                    match (true) {
                        $model instanceof Family => $add('family_registered', $model->created_at),
                        $model instanceof User && $model->role === 'kid' => $add('child_created', $model->created_at),
                        $model instanceof Goal => $add('goal_created', $model->created_at),
                        $model instanceof Award => $add('award_created', $model->created_at),
                        $model instanceof AwardRedemption => $add('reward_requested', $model->created_at),
                        default => null,
                    };
                    if ($model instanceof Goal && $model->status === 'completed') {
                        $add('goal_completed', $model->completed_at);
                    }
                    if ($model instanceof AwardRedemption && in_array($model->status, ['approved', 'delivered'], true)) {
                        // Legacy schema has no approved_at; label the approximate timestamp explicitly.
                        $add('reward_'.$model->status, $model->updated_at);
                    }
                }
                if ($rows) {
                    $inserted += DB::table('family_growth_events')->insertOrIgnore($rows);
                }
            });
        }
        Submission::query()->where('status', 'approved')->whereNotNull('approved_at')
            ->with('occurrence.goal')->chunkById(500, function ($submissions) use ($recorder, &$inserted) {
                foreach ($submissions as $submission) {
                    $goal = $submission->occurrence?->goal;
                    if ($goal?->family_id) {
                        $inserted += DB::table('family_growth_events')->insertOrIgnore($recorder->attributes(
                            $goal->family_id, 'goal_completed', 'goaloccurrence',
                            $submission->goal_occurrence_id, $submission->approved_at, 'historical',
                        ));
                    }
                }
            });
        $this->info("Imported {$inserted} historical evidence rows. Deleted/reopened history is not reconstructed.");

        return self::SUCCESS;
    }
}
