<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Goal;
use App\Models\GoalReflection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GoalReflectionsController extends Controller
{
    /**
     * Store a new reflection for a goal (kid only)
     */
    public function store(Request $request, Goal $goal)
    {
        $user = $request->user();

        if (! $user || $user->role !== 'kid') {
            return response()->json(['message' => __('app.reflection.kid_only')], 403);
        }

        // Ensure the goal belongs to the kid's family and is assigned to them
        if ($goal->family_id !== $user->family_id || $goal->child_id !== $user->id) {
            return response()->json(['message' => __('app.reflection.not_your_goal')], 403);
        }

        // Only completed goals can have reflections
        if ($goal->status !== Goal::STATUS_COMPLETED) {
            return response()->json(['message' => __('app.reflection.goal_not_completed')], 422);
        }

        $validated = $request->validate([
            'content' => 'required|string|max:500',
            'feeling' => 'nullable|string|in:'.implode(',', GoalReflection::FEELINGS),
        ]);

        $reflection = DB::transaction(function () use ($goal, $user, $validated) {
            // Upsert: create or update the reflection
            return GoalReflection::updateOrCreate(
                [
                    'goal_id' => $goal->id,
                    'user_id' => $user->id,
                ],
                [
                    'content' => $validated['content'],
                    'feeling' => $validated['feeling'] ?? null,
                ]
            );
        });

        return response()->json([
            'message' => __('app.reflection.saved'),
            'reflection' => $reflection,
        ]);
    }

    /**
     * Update an existing reflection
     */
    public function update(Request $request, Goal $goal)
    {
        $user = $request->user();

        if (! $user || $user->role !== 'kid') {
            return response()->json(['message' => __('app.reflection.kid_only')], 403);
        }

        $reflection = GoalReflection::where('goal_id', $goal->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $reflection) {
            return response()->json(['message' => __('app.reflection.not_found')], 404);
        }

        $validated = $request->validate([
            'content' => 'required|string|max:500',
            'feeling' => 'nullable|string|in:'.implode(',', GoalReflection::FEELINGS),
        ]);

        $reflection->update([
            'content' => $validated['content'],
            'feeling' => $validated['feeling'] ?? null,
        ]);

        return response()->json([
            'message' => __('app.reflection.updated'),
            'reflection' => $reflection,
        ]);
    }

    /**
     * Delete a reflection
     */
    public function destroy(Request $request, Goal $goal)
    {
        $user = $request->user();

        if (! $user || $user->role !== 'kid') {
            return response()->json(['message' => __('app.reflection.kid_only')], 403);
        }

        $reflection = GoalReflection::where('goal_id', $goal->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $reflection) {
            return response()->json(['message' => __('app.reflection.not_found')], 404);
        }

        $reflection->delete();

        return response()->json([
            'message' => __('app.reflection.deleted'),
        ]);
    }
}
