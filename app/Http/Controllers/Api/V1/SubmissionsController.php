<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GoalOccurrence;
use App\Models\Submission;
use App\Support\PrivateMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SubmissionsController extends Controller
{
    public function submit(Request $req, GoalOccurrence $occurrence)
    {
        $user = $req->user();
        abort_unless($occurrence->goal->child_id === $user->id
            && (int) $user->family_id > 0
            && (int) $occurrence->goal->family_id === (int) $user->family_id, 403);

        $sub = Submission::create([
            'goal_occurrence_id' => $occurrence->id,
            'child_id' => $user->id,
            'note' => $req->string('note'),
            'status' => 'submitted',
            'submitted_at' => Carbon::now(),
        ]);
        $occurrence->update(['status' => 'submitted']);

        return response()->json($sub->load('occurrence'), 201);
    }

    public function uploadEvidence(Request $req, GoalOccurrence $occurrence)
    {
        $user = $req->user();
        abort_unless($occurrence->goal->child_id === $user->id
            && (int) $user->family_id > 0
            && (int) $occurrence->goal->family_id === (int) $user->family_id, 403);
        $req->validate(['evidence' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,mp4', 'max:5120']]);
        $path = $req->file('evidence')->store('evidence', 'private_media');

        $sub = $occurrence->submission ?: Submission::where('goal_occurrence_id', $occurrence->id)->latest()->first();
        if (! $sub) {
            $sub = Submission::create(['goal_occurrence_id' => $occurrence->id, 'child_id' => $user->id]);
        }
        $oldPath = $sub->evidence_path;
        $sub->update(['evidence_path' => $path]);
        PrivateMedia::delete($oldPath);

        return ['evidence_url' => PrivateMedia::url($path)];
    }
}
