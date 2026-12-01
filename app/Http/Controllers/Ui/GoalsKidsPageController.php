<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Services\RewardProgressService;
use Illuminate\Http\Request;

class GoalsKidsPageController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u?->role === 'kid', 403);

        // The reward is what the goals are for, so it belongs on the screen the
        // kid lands on, not only behind a tap on /awards. For a kid the service
        // returns at most one row: their saving goal, or the cheapest award they
        // could still reach if they have not picked one.
        $savingGoal = app(RewardProgressService::class)->forUser($u)[0] ?? null;

        return inertia('Goals/KidIndex', [
            'goals' => [],
            'savingGoal' => $savingGoal,
        ]);
    }
}
