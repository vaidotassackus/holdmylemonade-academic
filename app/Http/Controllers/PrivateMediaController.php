<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use App\Models\Submission;
use App\Models\User;
use App\Support\PrivateMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PrivateMediaController extends Controller
{
    public function __invoke(Request $request, string $kind, string $filename): BinaryFileResponse
    {
        $path = $kind.'/'.$filename;
        abort_unless(PrivateMedia::validPath($path), 404);
        $actor = $request->user();

        if ($kind === 'avatars') {
            $allowed = User::query()->where('avatar_path', $path)
                ->where(function ($query) use ($actor) {
                    $query->whereKey($actor->id);
                    if ((int) $actor->family_id > 0) {
                        $query->orWhere('family_id', $actor->family_id);
                    }
                })->exists();
        } else {
            // Evidence belongs to the submitting child and their current parents.
            // Both the goal and child must still belong to the viewer's family.
            $allowed = (int) $actor->family_id > 0 && Submission::query()
                ->where('evidence_path', $path)
                ->whereHas('child', fn ($query) => $query->where('family_id', $actor->family_id))
                ->whereHas('occurrence.goal', fn ($query) => $query->where('family_id', $actor->family_id))
                ->where(function ($query) use ($actor) {
                    if ($actor->role !== 'parent') {
                        $query->where('child_id', $actor->id);
                    }
                })->exists();

            // Or the proof photo of a goal: the same rule, the kid whose
            // goal it is and the parents of that family.
            $allowed = $allowed || ((int) $actor->family_id > 0 && Goal::query()
                ->where('proof_path', $path)
                ->where('family_id', $actor->family_id)
                ->where(function ($query) use ($actor) {
                    if ($actor->role !== 'parent') {
                        $query->where('child_id', $actor->id);
                    }
                })->exists());
        }
        abort_unless($allowed, 404);

        $disk = Storage::disk('private_media');
        $root = realpath($disk->path(''));
        $file = realpath($disk->path($path));
        abort_unless($root && $file && str_starts_with($file, $root.DIRECTORY_SEPARATOR)
            && ! is_link($disk->path($path)) && is_file($file), 404);

        $mime = match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'mp4' => 'video/mp4',
        };

        // BinaryFileResponse supports range requests for videos, after authorization.
        return response()->file($file, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ])->setPrivate();
    }
}
