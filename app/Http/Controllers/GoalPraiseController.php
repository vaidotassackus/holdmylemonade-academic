<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use App\Models\GoalPraise;
use App\Models\User;
use App\Services\FirebasePushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class GoalPraiseController extends Controller
{
    public function store(Request $request, Goal $goal): JsonResponse
    {
        $parent = $request->user();

        if (! $parent || $parent->role !== 'parent') {
            abort(403);
        }

        if ((int) $goal->family_id !== (int) $parent->family_id || $goal->status !== Goal::STATUS_COMPLETED) {
            abort(403);
        }

        $child = User::query()
            ->whereKey($goal->child_id)
            ->where('family_id', $parent->family_id)
            ->where('role', 'kid')
            ->firstOrFail();

        $praise = GoalPraise::query()->firstOrCreate(
            [
                'parent_id' => $parent->id,
                'goal_id' => $goal->id,
            ],
            [
                'family_id' => $parent->family_id,
                'child_id' => $child->id,
                'message_key' => 'great_job',
            ],
        );

        if ($praise->wasRecentlyCreated && $child->notificationEnabled('push_enabled')) {
            try {
                app(FirebasePushService::class)->sendGoalPraise($child, $parent, $goal);
            } catch (\Throwable $exception) {
                Log::warning('goal_praise.push.failed', [
                    'praise_id' => $praise->id,
                    'child_id' => $child->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return response()->json([
            'id' => $praise->id,
            'created' => $praise->wasRecentlyCreated,
            'message_key' => $praise->message_key,
        ], $praise->wasRecentlyCreated ? 201 : 200);
    }
}
