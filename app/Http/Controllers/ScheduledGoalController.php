<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\ScheduledGoal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ScheduledGoalController extends Controller
{
    /**
     * Display scheduled goals for the family (Premium only)
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Only for parents
        if ($user->role !== 'parent') {
            abort(403, __('app.scheduled_goal.parent_only_manage'));
        }

        // Check if family is premium
        $family = Family::find($user->family_id);
        if (! $family || ! $family->hasActivePremium()) {
            abort(403, __('app.scheduled_goal.premium_only'));
        }

        // Get scheduled goals
        $scheduledGoals = ScheduledGoal::where('family_id', $user->family_id)
            ->with('child:id,name')
            ->orderBy('is_active', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($goal) {
                return [
                    'id' => $goal->id,
                    'title' => $goal->title,
                    'description' => $goal->description,
                    'target_lemo' => $goal->target_lemo,
                    'frequency' => $goal->frequency,
                    'day_of_week' => $goal->day_of_week,
                    'day_of_month' => $goal->day_of_month,
                    'is_active' => $goal->is_active,
                    'child_id' => $goal->child_id,
                    'child_name' => $goal->child ? $goal->child->name : __('app.scheduled_goal.all_kids'),
                    'next_generation_date' => $goal->next_generation_date?->format('Y-m-d'),
                    'last_generated_at' => $goal->last_generated_at?->format('Y-m-d H:i'),
                ];
            });

        // Get kids for the dropdown
        $kids = User::where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('ScheduledGoals/Index', [
            'scheduledGoals' => $scheduledGoals,
            'kids' => $kids,
        ]);
    }

    /**
     * Store a new scheduled goal
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Only for parents
        if ($user->role !== 'parent') {
            abort(403, __('app.scheduled_goal.parent_only_create'));
        }

        // Check if family is premium
        $family = Family::find($user->family_id);
        if (! $family || ! $family->hasActivePremium()) {
            abort(403, __('app.scheduled_goal.premium_only'));
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'target_lemo' => 'required|integer|min:1',
            'frequency' => 'required|in:daily,weekly,monthly',
            'day_of_week' => 'nullable|integer|min:0|max:7',
            'day_of_month' => 'nullable|integer|min:1|max:31',
            'child_id' => 'nullable|exists:users,id',
        ]);

        // Calculate next generation date
        $nextDate = $this->calculateNextDate(
            $validated['frequency'],
            $validated['day_of_week'] ?? null,
            $validated['day_of_month'] ?? null
        );

        $scheduledGoal = ScheduledGoal::create([
            'family_id' => $user->family_id,
            'user_id' => $user->id,
            'child_id' => $validated['child_id'] ?? null,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'target_lemo' => $validated['target_lemo'],
            'frequency' => $validated['frequency'],
            'day_of_week' => $validated['day_of_week'] ?? null,
            'day_of_month' => $validated['day_of_month'] ?? null,
            'is_active' => true,
            'next_generation_date' => $nextDate,
        ]);

        return redirect()->route('scheduled-goals.index')
            ->with('success', __('app.scheduled_goal.created'));
    }

    /**
     * Update an existing scheduled goal
     */
    public function update(Request $request, ScheduledGoal $scheduledGoal)
    {
        $user = $request->user();

        // Check ownership
        if ($scheduledGoal->family_id !== $user->family_id) {
            abort(403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'target_lemo' => 'required|integer|min:1',
            'frequency' => 'required|in:daily,weekly,monthly',
            'day_of_week' => 'nullable|integer|min:0|max:7',
            'day_of_month' => 'nullable|integer|min:1|max:31',
            'child_id' => 'nullable|exists:users,id',
            'is_active' => 'required|boolean',
        ]);

        $shouldRecalculate = $scheduledGoal->frequency !== $validated['frequency'];
        if (! $shouldRecalculate && $validated['frequency'] === 'weekly') {
            $shouldRecalculate = (int) ($scheduledGoal->day_of_week ?? 0) !== (int) ($validated['day_of_week'] ?? 0);
        }
        if (! $shouldRecalculate && $validated['frequency'] === 'monthly') {
            $shouldRecalculate = (int) ($scheduledGoal->day_of_month ?? 1) !== (int) ($validated['day_of_month'] ?? 1);
        }

        // Calculate next generation date if schedule changed
        if ($shouldRecalculate) {
            $validated['next_generation_date'] = $this->calculateNextDate(
                $validated['frequency'],
                $validated['day_of_week'] ?? null,
                $validated['day_of_month'] ?? null
            );
        }

        $scheduledGoal->update($validated);

        return redirect()->route('scheduled-goals.index')
            ->with('success', __('app.scheduled_goal.updated'));
    }

    /**
     * Delete a scheduled goal
     */
    public function destroy(ScheduledGoal $scheduledGoal, Request $request)
    {
        $user = $request->user();

        // Check ownership
        if ($scheduledGoal->family_id !== $user->family_id) {
            abort(403);
        }

        $scheduledGoal->delete();

        return redirect()->route('scheduled-goals.index')
            ->with('success', __('app.scheduled_goal.deleted'));
    }

    /**
     * Calculate the next generation date based on frequency
     */
    private function calculateNextDate($frequency, $dayOfWeek = null, $dayOfMonth = null): Carbon
    {
        $now = Carbon::today();

        switch ($frequency) {
            case 'daily':
                return $now->addDay();

            case 'weekly':
                $targetDay = $dayOfWeek ?? 0;
                $next = $now->addDay();
                if ($targetDay === 7) {
                    while (! $next->isWeekday()) {
                        $next->addDay();
                    }

                    return $next;
                }
                while ($next->dayOfWeekIso - 1 != $targetDay) {
                    $next->addDay();
                }

                return $next;

            case 'monthly':
                $targetDay = $dayOfMonth ?? 1;
                $next = $now->addMonth()->startOfMonth()->addDays($targetDay - 1);
                if ($next->day != $targetDay && $targetDay > 28) {
                    $next = $now->addMonth()->endOfMonth();
                }

                return $next;

            default:
                return $now->addDay();
        }
    }
}
