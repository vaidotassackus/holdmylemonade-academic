<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoalOccurrence;
use App\Models\Submission;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalsController extends Controller
{
    private const MAX_APPROVAL_POINTS = 100_000;

    public function approve(Request $request, Submission $submission, WalletService $wallet): JsonResponse
    {
        $submission->loadMissing('occurrence.goal');
        $goal = $submission->occurrence?->goal;
        abort_unless($goal, 404);
        $this->authorize('approve', $goal);

        $validated = $request->validate([
            'points' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_APPROVAL_POINTS],
        ]);

        $result = DB::transaction(function () use ($submission, $validated, $request, $wallet): array {
            $lockedSubmission = Submission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);
            $occurrence = GoalOccurrence::query()
                ->lockForUpdate()
                ->findOrFail($lockedSubmission->goal_occurrence_id);
            $goal = $occurrence->goal()->firstOrFail();

            $this->authorize('approve', $goal);

            if ($lockedSubmission->status === 'approved') {
                $existingCredit = WalletTransaction::query()
                    ->where('submission_id', $lockedSubmission->id)
                    ->first();

                return [
                    'ok' => true,
                    'awarded' => (int) ($existingCredit?->amount ?? $occurrence->points_awarded ?? 0),
                    'already_approved' => true,
                ];
            }

            abort_unless($lockedSubmission->status === 'submitted', 409, 'Only submitted items can be approved.');

            $amount = (int) ($validated['points'] ?? $goal->base_points ?? 10);
            if ($amount < 1 || $amount > self::MAX_APPROVAL_POINTS) {
                throw ValidationException::withMessages([
                    'points' => ['The points must be between 1 and '.self::MAX_APPROVAL_POINTS.'.'],
                ]);
            }

            $lockedSubmission->update([
                'status' => 'approved',
                'approved_at' => now(),
                'approved_by' => $request->user()->id,
            ]);

            $occurrence->update([
                'status' => 'approved',
                'points_awarded' => $amount,
            ]);

            app(\App\Services\FamilyGrowthRecorder::class)->record(
                (int) $goal->family_id, 'goal_completed', 'goaloccurrence',
                (int) $occurrence->id, $lockedSubmission->approved_at,
            );

            $wallet->credit(
                (int) $goal->child_id,
                $amount,
                'Goal approved',
                (int) $request->user()->id,
                [
                    'source' => 'goal_submission',
                    'goal_id' => (int) $goal->id,
                    'occurrence_id' => (int) $occurrence->id,
                    'submission_id' => (int) $lockedSubmission->id,
                ],
                (int) $lockedSubmission->id,
            );

            return [
                'ok' => true,
                'awarded' => $amount,
                'already_approved' => false,
            ];
        });

        return response()->json($result);
    }

    public function reject(Request $request, Submission $submission): JsonResponse
    {
        $submission->loadMissing('occurrence.goal');
        $goal = $submission->occurrence?->goal;
        abort_unless($goal, 404);
        $this->authorize('approve', $goal);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = DB::transaction(function () use ($submission, $request, $validated): array {
            $lockedSubmission = Submission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);
            $occurrence = GoalOccurrence::query()
                ->lockForUpdate()
                ->findOrFail($lockedSubmission->goal_occurrence_id);
            $goal = $occurrence->goal()->firstOrFail();

            $this->authorize('approve', $goal);

            if ($lockedSubmission->status === 'rejected') {
                return ['ok' => true, 'already_rejected' => true];
            }

            abort_unless($lockedSubmission->status === 'submitted', 409, 'Only submitted items can be rejected.');

            $lockedSubmission->update([
                'status' => 'rejected',
                'approved_by' => $request->user()->id,
                'rejection_reason' => $validated['reason'] ?? null,
            ]);
            $occurrence->update(['status' => 'rejected']);

            return ['ok' => true, 'already_rejected' => false];
        });

        return response()->json($result);
    }
}
