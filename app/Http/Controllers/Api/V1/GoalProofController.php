<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Goal;
use App\Support\PrivateMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A photo as proof of a finished goal, for the native app: the kid whose
 * goal it is (or a parent of the family) attaches one, replaces it or takes
 * it away. The file is private media, seen only inside the family.
 */
class GoalProofController extends Controller
{
    public function store(Request $request, Goal $goal): JsonResponse
    {
        $this->authorizeFor($request, $goal);

        if ($goal->status !== Goal::STATUS_COMPLETED) {
            return response()->json(['message' => __('goals.errors.proof_only_completed')], 409);
        }

        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:20480'],
        ]);

        $oldPath = $goal->proof_path;
        $goal->forceFill(['proof_path' => $validated['photo']->store('evidence', 'private_media')])->save();
        PrivateMedia::delete($oldPath);

        return response()->json(['proof_url' => $goal->proof_url]);
    }

    public function destroy(Request $request, Goal $goal): JsonResponse
    {
        $this->authorizeFor($request, $goal);

        $oldPath = $goal->proof_path;
        $goal->forceFill(['proof_path' => null])->save();
        PrivateMedia::delete($oldPath);

        return response()->json(['proof_url' => null]);
    }

    private function authorizeFor(Request $request, Goal $goal): void
    {
        $user = $request->user();
        $sameFamily = (int) $user->family_id > 0 && (int) $goal->family_id === (int) $user->family_id;

        abort_unless(
            $sameFamily && ($user->role === 'parent' || (int) $goal->child_id === (int) $user->id),
            403
        );
    }
}
