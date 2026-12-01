<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\ScheduledGoal;
use App\Models\User;
use App\Services\StarterPackService;
use App\Support\AvatarManager;
use Illuminate\Http\Request;

class GoalsParentPageController extends Controller
{
    /**
     * Šeimos tikslų peržiūra (tėvui), grupuojant pagal vaiką.
     */
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'parent', 403);

        $familyId = $request->user()->family_id;

        $kids = User::where('family_id', $familyId)
            ->where('role', 'kid')
            ->orderBy('name')
            ->get(['id', 'name', 'avatar_path'])
            ->map(function ($kid) {
                return [
                    'id' => $kid->id,
                    'name' => $kid->name,
                    'avatar_url' => AvatarManager::url($kid->avatar_path ?? null),
                ];
            });

        // Get scheduled goals for premium families
        $scheduledGoals = [];
        $family = Family::find($familyId);
        if ($family && $family->hasActivePremium()) {
            $scheduledGoals = ScheduledGoal::where('family_id', $familyId)
                ->where('is_active', true)
                ->with('child:id,name')
                ->orderBy('created_at', 'desc')
                ->limit(5) // Only show latest 5 in the sidebar
                ->get()
                ->map(function ($goal) {
                    return [
                        'id' => $goal->id,
                        'title' => $goal->title,
                        'frequency' => $goal->frequency,
                        'target_lemo' => $goal->target_lemo,
                        'child_name' => $goal->child ? $goal->child->name : __('app.scheduled_goal.all_kids'),
                        'next_generation_date' => $goal->next_generation_date?->format('M j'),
                    ];
                });
        }

        return inertia('Goals/ParentIndex', [
            'goals' => [],
            'kids' => $kids,
            'scheduledGoals' => $scheduledGoals,
            'starterPacks' => app(StarterPackService::class)->catalogFor($request->user()),
        ]);
    }
}
