<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\ScheduledGoal;
use App\Services\ScheduledGoalSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Routines (scheduled goals) as JSON for the native app. The web keeps its
 * Inertia page in ScheduledGoalController; both share the date rule in
 * ScheduledGoalSchedule. Premium only, like the web.
 */
class ScheduledGoalsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensurePremium((int) $user->family_id);

        $routines = ScheduledGoal::query()
            ->where('family_id', $user->family_id)
            ->with('child:id,name')
            ->orderByDesc('is_active')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ScheduledGoal $routine) => $this->present($routine));

        return response()->json(['data' => $routines]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensurePremium((int) $user->family_id);

        $data = $this->validated($request, (int) $user->family_id);

        $routine = ScheduledGoal::query()->create([
            'family_id' => $user->family_id,
            'user_id' => $user->id,
            'child_id' => $data['child_id'] ?? null,
            'title' => trim($data['title']),
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'target_lemo' => (int) $data['target_lemo'],
            'frequency' => $data['frequency'],
            'day_of_week' => $data['day_of_week'] ?? null,
            'day_of_month' => $data['day_of_month'] ?? null,
            'is_active' => true,
            'next_generation_date' => ScheduledGoalSchedule::nextDate(
                $data['frequency'],
                $data['day_of_week'] ?? null,
                $data['day_of_month'] ?? null,
            ),
        ]);

        return response()->json(['data' => $this->present($routine->load('child:id,name'))], 201);
    }

    public function update(Request $request, ScheduledGoal $scheduledGoal): JsonResponse
    {
        $user = $request->user();
        abort_unless((int) $scheduledGoal->family_id === (int) $user->family_id, 403);
        $this->ensurePremium((int) $user->family_id);

        $data = $this->validated($request, (int) $user->family_id, withActive: true);

        $changed = $scheduledGoal->frequency !== $data['frequency']
            || ($data['frequency'] === 'weekly' && (int) ($scheduledGoal->day_of_week ?? 0) !== (int) ($data['day_of_week'] ?? 0))
            || ($data['frequency'] === 'monthly' && (int) ($scheduledGoal->day_of_month ?? 1) !== (int) ($data['day_of_month'] ?? 1));

        $scheduledGoal->fill([
            'child_id' => $data['child_id'] ?? null,
            'title' => trim($data['title']),
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'target_lemo' => (int) $data['target_lemo'],
            'frequency' => $data['frequency'],
            'day_of_week' => $data['day_of_week'] ?? null,
            'day_of_month' => $data['day_of_month'] ?? null,
            'is_active' => (bool) $data['is_active'],
        ]);

        if ($changed) {
            $scheduledGoal->next_generation_date = ScheduledGoalSchedule::nextDate(
                $data['frequency'],
                $data['day_of_week'] ?? null,
                $data['day_of_month'] ?? null,
            );
        }

        $scheduledGoal->save();

        return response()->json(['data' => $this->present($scheduledGoal->load('child:id,name'))]);
    }

    public function destroy(Request $request, ScheduledGoal $scheduledGoal): Response
    {
        abort_unless((int) $scheduledGoal->family_id === (int) $request->user()->family_id, 403);

        $scheduledGoal->delete();

        return response()->noContent();
    }

    private function validated(Request $request, int $familyId, bool $withActive = false): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'target_lemo' => ['required', 'integer', 'min:1'],
            'frequency' => ['required', 'in:daily,weekly,monthly'],
            'day_of_week' => ['nullable', 'integer', 'min:0', 'max:7'],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            // Unlike the web form, a kid from another family is refused.
            'child_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($query) => $query->where('family_id', $familyId)->where('role', 'kid')
                ),
            ],
            'is_active' => [$withActive ? 'required' : 'sometimes', 'boolean'],
        ]);

        // Only the field that matters for the frequency is kept.
        $data['day_of_week'] = $data['frequency'] === 'weekly' && isset($data['day_of_week']) ? (int) $data['day_of_week'] : null;
        $data['day_of_month'] = $data['frequency'] === 'monthly' && isset($data['day_of_month']) ? (int) $data['day_of_month'] : null;
        $data['child_id'] = isset($data['child_id']) ? (int) $data['child_id'] : null;

        return $data;
    }

    private function ensurePremium(int $familyId): void
    {
        $family = Family::query()->find($familyId);
        abort_unless($family?->hasActivePremium(), 403, __('app.scheduled_goal.premium_only'));
    }

    private function present(ScheduledGoal $routine): array
    {
        return [
            'id' => (int) $routine->id,
            'title' => (string) $routine->title,
            'description' => $routine->description,
            'target_lemo' => (int) $routine->target_lemo,
            'frequency' => (string) $routine->frequency,
            'day_of_week' => $routine->day_of_week,
            'day_of_month' => $routine->day_of_month,
            'is_active' => (bool) $routine->is_active,
            'child_id' => $routine->child_id ? (int) $routine->child_id : null,
            'child_name' => $routine->child?->name,
            'next_generation_date' => $routine->next_generation_date?->format('Y-m-d'),
            'last_generated_at' => $routine->last_generated_at?->toIso8601String(),
        ];
    }
}
