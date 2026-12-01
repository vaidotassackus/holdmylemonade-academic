<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Award;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class RewardsController extends Controller
{
    public function index(Request $req)
    {
        $user = $req->user();
        abort_unless($user?->role === 'kid', 403);

        $query = Award::query()
            ->where('family_id', $user->family_id)
            ->availableToChild((int) $user->id);

        if (Schema::hasColumn('awards', 'consumed_at')) {
            $query->whereNull('consumed_at');
        }

        return $query
            ->orderBy('price_lemo')
            ->get()
            ->map(fn (Award $award) => [
                'id' => $award->id,
                'title' => $award->title,
                'description' => $award->description,
                'price' => (int) ($award->price_lemo ?? 0),
                'price_lemo' => (int) ($award->price_lemo ?? 0),
                'image' => $award->image,
            ])
            ->values();
    }

    public function store(Request $req)
    {
        $user = $req->user();
        abort_unless($user?->role === 'parent' && $user->family_id, 403);

        $data = $req->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'cost' => ['required', 'integer', 'min:1'],
        ]);

        return Award::create([
            'family_id' => $user->family_id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'price_lemo' => (int) $data['cost'],
            'created_by' => $user->id,
        ]);
    }

    public function redeem(Request $req, Award $reward)
    {
        return app(AwardRedemptionsController::class)->redeem($req, $reward);
    }
}
