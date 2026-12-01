<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Services\AiWeeklyPlannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AiPlannerPageController extends Controller
{
    public function __construct(private AiWeeklyPlannerService $planner) {}

    public function index(Request $request)
    {
        return inertia('Parents/AiPlanner', [
            'planner' => $this->plannerFor($request),
        ]);
    }

    /**
     * GET /api/v1/weekly-planner: the same plans for the native app, without
     * what only the web page draws (the scoring model, the comparison with
     * simpler methods, links into web pages).
     */
    public function json(Request $request): JsonResponse
    {
        $planner = $this->plannerFor($request);

        $plans = collect($planner['plans'] ?? [])->map(fn (array $plan) => [
            'rank' => (int) $plan['rank'],
            'score' => (float) $plan['score'],
            'summary' => (string) $plan['summary'],
            'kids' => collect($plan['kids'] ?? [])->map(fn (array $kid) => [
                'id' => (int) $kid['id'],
                'name' => (string) $kid['name'],
                'items' => collect($kid['items'] ?? [])->map(fn (array $item) => [
                    'id' => (string) $item['id'],
                    'title' => (string) $item['title'],
                    'description' => (string) ($item['description'] ?? ''),
                    'target_lemo' => (int) $item['target_lemo'],
                    'category_label' => (string) ($item['category_label'] ?? ''),
                    'reason' => (string) ($item['reason'] ?? ''),
                    'locked' => (bool) ($item['locked'] ?? false),
                ])->values(),
            ])->values(),
        ])->values();

        return response()->json([
            'focus' => $planner['focus'],
            'week_intensity' => $planner['week_intensity'],
            'goals_per_kid' => $planner['goals_per_kid'],
            'locked' => $planner['locked_candidate_ids'],
            'seed' => $planner['algorithm']['seed'] ?? null,
            'has_kids' => (bool) $planner['has_kids'],
            'kids' => $planner['available_kids'],
            'focus_modes' => $planner['available_focus_modes'],
            'week_intensities' => $planner['available_week_intensities'],
            'goal_counts' => $planner['available_goal_counts'],
            'week' => $planner['weekly_session'],
            'plans' => $plans,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function plannerFor(Request $request): array
    {
        abort_unless($request->user()?->role === 'parent', 403);

        $selectedKidIds = collect((array) $request->query('kids', []))
            ->map(fn ($value) => (int) $value)
            ->filter(fn ($value) => $value > 0)
            ->values()
            ->all();
        $lockedCandidateIds = collect((array) $request->query('locked', []))
            ->filter(fn ($value) => is_string($value) && str_contains($value, ':'))
            ->values()
            ->all();

        return $this->planner->buildForParent($request->user(), [
            'focus' => (string) $request->query('focus', 'balanced'),
            'week_intensity' => (string) $request->query('week_intensity', 'normal'),
            'goals_per_kid' => (int) $request->query('goals_per_kid', 2),
            'selected_kid_ids' => $selectedKidIds,
            'locked_candidate_ids' => $lockedCandidateIds,
            'locale' => app()->getLocale(),
        ]);
    }

    public function apply(Request $request)
    {
        abort_unless($request->user()?->role === 'parent', 403);

        $validated = $request->validate([
            'rank' => ['required', 'integer', 'min:1'],
            'focus' => ['required', 'in:balanced,recovery,challenge,streak'],
            'week_intensity' => ['required', 'in:light,normal,push'],
            'goals_per_kid' => ['required', 'integer', 'min:1', 'max:4'],
            'seed' => ['nullable', 'integer'],
            'kids' => ['nullable', 'array'],
            'kids.*' => ['integer', 'min:1'],
            'locked' => ['nullable', 'array'],
            'locked.*' => ['string'],
        ]);

        try {
            $result = $this->planner->applyPlanForParent($request->user(), [
                'rank' => (int) $validated['rank'],
                'focus' => (string) $validated['focus'],
                'week_intensity' => (string) $validated['week_intensity'],
                'goals_per_kid' => (int) $validated['goals_per_kid'],
                'selected_kid_ids' => $validated['kids'] ?? [],
                'locked_candidate_ids' => $validated['locked'] ?? [],
                'seed' => $validated['seed'] ?? null,
                'locale' => app()->getLocale(),
            ]);
        } catch (InvalidArgumentException $exception) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->with('error', $exception->getMessage());
        }

        if ($request->wantsJson()) {
            return response()->json(['created_count' => (int) $result['created_count']]);
        }

        return redirect()->route('goals.parent', [
            'tab' => 'active',
            'source' => 'ai_planner',
        ])->with('success', "Applied AI plan #{$validated['rank']}: {$result['created_count']} goals created.");
    }
}
