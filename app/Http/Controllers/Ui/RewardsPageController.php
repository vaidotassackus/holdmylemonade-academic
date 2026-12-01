<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\Award;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class RewardsPageController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'kid', 403);

        $query = Award::query()
            ->where('family_id', $request->user()->family_id)
            ->availableToChild((int) $request->user()->id)
            ->orderBy('price_lemo');

        if (Schema::hasColumn('awards', 'consumed_at')) {
            $query->whereNull('consumed_at');
        }

        $rewards = $query
            ->get();

        return inertia('Rewards/Index', [
            'initial' => [
                'rewards' => $rewards->map(fn (Award $award) => [
                    'id' => $award->id,
                    'title' => $award->title,
                    'description' => $award->description,
                    'price' => (int) ($award->price_lemo ?? 0),
                    'price_lemo' => (int) ($award->price_lemo ?? 0),
                ])->values(),
            ],
        ]);
    }
}
