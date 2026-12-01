<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\WeeklyChallenge;
use App\Support\AvatarManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ChallengesPageController extends Controller
{
    private const TEMPLATES = [
        'team_sprint' => [
            'title' => 'Team Sprint',
            'target' => 12,
        ],
        'weekly_streak' => [
            'title' => 'Weekly streak',
            'target' => 7,
        ],
        'weekend_boost' => [
            'title' => 'Weekend Boost',
            'target' => 8,
        ],
    ];

    public function index(Request $request)
    {
        return inertia('Challenges/Index', $this->props($request));
    }

    /**
     * GET /api/v1/challenges: this week's three family challenges for the
     * native app, for parents and kids alike.
     */
    public function json(Request $request): JsonResponse
    {
        return response()->json($this->jsonPayload($this->props($request)));
    }

    /**
     * The page's props with the keys the API uses.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function jsonPayload(array $props): array
    {
        return [
            'is_premium' => (bool) $props['isPremium'],
            'challenges' => $props['challenges'],
            'week_start' => $props['weekStart'] ?? null,
            'week_end' => $props['weekEnd'] ?? null,
            'reward_per_kid' => (int) $props['defaultReward'],
            'kids_count' => (int) $props['kidsCount'],
            'can_edit_reward' => (bool) ($props['canEditReward'] ?? false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function props(Request $request): array
    {
        $user = $request->user();
        abort_unless($user && in_array($user->role, ['parent', 'kid'], true), 403);

        $familyId = $user->family_id;
        $family = $familyId ? Family::find($familyId) : null;
        $isPremium = $family ? $family->hasActivePremium() : false;

        if (! $isPremium || ! $familyId) {
            return [
                'isPremium' => false,
                'challenges' => [],
                'defaultReward' => 10,
                'kidsCount' => 0,
            ];
        }

        $weekStart = Carbon::now()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $weekEnd = Carbon::now()->endOfWeek(Carbon::SUNDAY)->endOfDay();

        $challenges = $this->ensureWeekChallenges($familyId, $user->id, $weekStart, $weekEnd);

        $kids = User::where('family_id', $familyId)
            ->where('role', 'kid')
            ->orderBy('name')
            ->get(['id', 'name', 'avatar_path']);

        $today = Carbon::today();
        $memberProgress = $this->memberProgress($familyId, $kids, $weekStart, $weekEnd, $today);

        $challengesPayload = $challenges->map(function (WeeklyChallenge $challenge) use ($today, $memberProgress) {
            $type = $challenge->type === 'early_bird' ? 'weekly_streak' : $challenge->type;
            $progress = $this->countProgress($challenge->family_id, $type, $challenge->start_date, $challenge->end_date);
            $target = $type === 'weekly_streak' ? 7 : $challenge->target_count;
            $percent = $target > 0 ? min(100, (int) round(($progress / $target) * 100)) : 0;
            $isComplete = $progress >= $target;
            $remaining = $this->remainingPotentialDays($type, $challenge->end_date, $today);
            if ($challenge->rewarded_at) {
                $status = 'rewarded';
            } elseif ($isComplete) {
                $status = 'completed';
            } elseif ($type === 'weekly_streak') {
                $status = ($progress + $remaining) < $target ? 'failed' : 'in_progress';
            } else {
                $status = $remaining === 0 ? 'failed' : 'in_progress';
            }

            return [
                'id' => $challenge->id,
                'type' => $type,
                'title' => $challenge->title,
                'target_count' => $target,
                'reward_per_kid' => $challenge->reward_per_kid,
                'start_date' => $challenge->start_date?->format('Y-m-d'),
                'end_date' => $challenge->end_date?->format('Y-m-d'),
                'status' => $status,
                'progress_count' => $progress,
                'progress_percent' => $percent,
                'completed_at' => $challenge->completed_at?->format('Y-m-d'),
                'rewarded_at' => $challenge->rewarded_at?->format('Y-m-d'),
                'members' => $this->challengeMembers($memberProgress[$type] ?? collect(), $status, $type, $target),
            ];
        });

        $rewardPerKid = (int) ($challengesPayload->first()['reward_per_kid'] ?? 10);

        return [
            'isPremium' => true,
            'challenges' => $challengesPayload,
            'weekStart' => $weekStart->toDateString(),
            'weekEnd' => $weekEnd->toDateString(),
            'defaultReward' => $rewardPerKid,
            'kidsCount' => $kids->count(),
            'canEditReward' => $user->role === 'parent',
        ];
    }

    public function updateReward(Request $request)
    {
        abort_unless($request->user()?->role === 'parent', 403);

        $familyId = $request->user()->family_id;
        $family = $familyId ? Family::find($familyId) : null;
        abort_unless($family && $family->hasActivePremium(), 403);

        $validated = $request->validate([
            'reward_per_kid' => ['required', 'integer', 'min:1'],
        ]);

        $weekStart = Carbon::now()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $weekEnd = Carbon::now()->endOfWeek(Carbon::SUNDAY)->endOfDay();

        $challenges = $this->ensureWeekChallenges($familyId, $request->user()->id, $weekStart, $weekEnd);

        foreach ($challenges as $challenge) {
            $challenge->reward_per_kid = (int) $validated['reward_per_kid'];
            $challenge->save();
        }

        // The native app gets the week back with the new reward in it.
        if ($request->expectsJson()) {
            return response()->json($this->jsonPayload($this->props($request)));
        }

        return back()->with('success', __('challenges.toast.rewardUpdated'));
    }

    private function countProgress(int $familyId, string $type, $startDate, $endDate): int
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        if ($type === 'weekly_streak') {
            $kids = User::where('family_id', $familyId)
                ->where('role', 'kid')
                ->get(['id']);
            if ($kids->isEmpty()) {
                return 0;
            }
            $progressEnd = Carbon::today()->min($end);
            $completions = DailyCompletion::whereIn('user_id', $kids->pluck('id'))
                ->whereBetween('completion_date', [$start->toDateString(), $progressEnd->toDateString()])
                ->get(['user_id', 'completion_date']);

            $dayMap = [];
            foreach ($completions as $row) {
                $dayKey = Carbon::parse($row->completion_date)->toDateString();
                $dayMap[$dayKey] ??= [];
                $dayMap[$dayKey][$row->user_id] = true;
            }

            $qualifiedDays = 0;
            $cursor = $start->copy();
            while ($cursor->lte($progressEnd)) {
                $dayKey = $cursor->toDateString();
                $completed = $dayMap[$dayKey] ?? [];
                if (count($completed) === $kids->count()) {
                    $qualifiedDays++;
                }
                $cursor->addDay();
            }

            return $qualifiedDays;
        }

        $goals = Goal::forFamily($familyId)
            ->where('status', Goal::STATUS_COMPLETED)
            ->whereBetween('completed_at', [$start, $end])
            ->get(['completed_at']);

        if ($type === 'weekend_boost') {
            $goals = $goals->filter(fn ($goal) => $goal->completed_at
                && in_array($goal->completed_at->dayOfWeek, [Carbon::SATURDAY, Carbon::SUNDAY], true)
            );
        }

        return $goals->count();
    }

    private function ensureWeekChallenges(int $familyId, ?int $userId, Carbon $weekStart, Carbon $weekEnd)
    {
        $existing = WeeklyChallenge::where('family_id', $familyId)
            ->whereDate('start_date', $weekStart->toDateString())
            ->get()
            ->keyBy('type');

        if ($existing->has('early_bird') && ! $existing->has('weekly_streak')) {
            $legacy = $existing->get('early_bird');
            $legacy->type = 'weekly_streak';
            $legacy->title = self::TEMPLATES['weekly_streak']['title'];
            $legacy->target_count = 7;
            $legacy->save();
            $existing->forget('early_bird');
            $existing->put('weekly_streak', $legacy);
        }

        foreach (self::TEMPLATES as $type => $template) {
            if ($existing->has($type)) {
                continue;
            }
            $existing->put($type, WeeklyChallenge::create([
                'family_id' => $familyId,
                'created_by' => $userId,
                'type' => $type,
                'title' => $template['title'],
                'target_count' => $template['target'],
                'reward_per_kid' => 10,
                'start_date' => $weekStart->toDateString(),
                'end_date' => $weekEnd->toDateString(),
                'status' => 'active',
            ]));
        }

        $order = collect(array_keys(self::TEMPLATES));

        return $order->map(fn ($type) => $existing->get($type))->filter()->values();
    }

    private function kidsCount(int $familyId): int
    {
        return User::where('family_id', $familyId)
            ->where('role', 'kid')
            ->count();
    }

    private function memberProgress(int $familyId, Collection $kids, Carbon $weekStart, Carbon $weekEnd, Carbon $today): array
    {
        $completedGoals = Goal::forFamily($familyId)
            ->where('status', Goal::STATUS_COMPLETED)
            ->whereBetween('completed_at', [$weekStart, $weekEnd])
            ->get(['child_id', 'completed_at']);

        $goalCounts = $completedGoals
            ->groupBy('child_id')
            ->map(fn ($goals) => $goals->count());

        $goalCountsByDay = $completedGoals
            ->groupBy('child_id')
            ->map(fn ($goals) => $goals
                ->groupBy(fn ($goal) => $goal->completed_at->toDateString())
                ->map(fn ($dailyGoals) => $dailyGoals->count())
            );

        $weekendGoalCounts = $completedGoals
            ->filter(fn ($goal) => $goal->completed_at
                && in_array($goal->completed_at->dayOfWeek, [Carbon::SATURDAY, Carbon::SUNDAY], true)
            )
            ->groupBy('child_id')
            ->map(fn ($goals) => $goals->count());

        $progressEnd = $today->copy()->min($weekEnd);
        $completionDates = DailyCompletion::whereIn('user_id', $kids->pluck('id'))
            ->whereBetween('completion_date', [$weekStart->toDateString(), $progressEnd->toDateString()])
            ->get(['user_id', 'completion_date'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows
                ->map(fn ($row) => Carbon::parse($row->completion_date)->toDateString())
                ->unique()
                ->values()
            );

        $requiredPastDays = 0;
        $lastRequiredDay = $today->copy()->subDay()->min($weekEnd);
        if ($lastRequiredDay->gte($weekStart)) {
            $requiredPastDays = $weekStart->copy()->startOfDay()->diffInDays($lastRequiredDay->startOfDay()) + 1;
        }

        $baseMember = fn (User $kid) => [
            'id' => $kid->id,
            'name' => $kid->name,
            'avatar_url' => AvatarManager::url($kid->avatar_path),
        ];

        return [
            'team_sprint' => $kids->map(function (User $kid) use ($baseMember, $goalCounts, $goalCountsByDay, $weekStart, $weekEnd, $today) {
                return [
                    ...$baseMember($kid),
                    'progress_count' => (int) ($goalCounts[$kid->id] ?? 0),
                    'progress_kind' => 'goals',
                    'status' => ($goalCounts[$kid->id] ?? 0) > 0 ? 'completed' : 'in_progress',
                    'days' => $this->memberDays(
                        'team_sprint',
                        $goalCountsByDay[$kid->id] ?? collect(),
                        $weekStart,
                        $weekEnd,
                        $today,
                    ),
                ];
            }),
            'weekly_streak' => $kids->map(function (User $kid) use ($baseMember, $completionDates, $requiredPastDays, $today, $weekStart, $weekEnd) {
                $dates = $completionDates[$kid->id] ?? collect();
                $progress = $dates->count();
                $completedPastDays = $dates
                    ->filter(fn ($date) => Carbon::parse($date)->lt($today))
                    ->count();

                if ($progress >= 7) {
                    $status = 'completed';
                } elseif ($completedPastDays < $requiredPastDays || $today->gt($weekEnd)) {
                    $status = 'failed';
                } else {
                    $status = 'in_progress';
                }

                return [
                    ...$baseMember($kid),
                    'progress_count' => $progress,
                    'target_count' => 7,
                    'progress_kind' => 'days',
                    'status' => $status,
                    'days' => $this->memberDays(
                        'weekly_streak',
                        $dates->mapWithKeys(fn ($date) => [$date => 1]),
                        $weekStart,
                        $weekEnd,
                        $today,
                    ),
                ];
            }),
            'weekend_boost' => $kids->map(function (User $kid) use ($baseMember, $weekendGoalCounts, $goalCountsByDay, $weekStart, $weekEnd, $today) {
                return [
                    ...$baseMember($kid),
                    'progress_count' => (int) ($weekendGoalCounts[$kid->id] ?? 0),
                    'progress_kind' => 'goals',
                    'status' => ($weekendGoalCounts[$kid->id] ?? 0) > 0 ? 'completed' : 'in_progress',
                    'days' => $this->memberDays(
                        'weekend_boost',
                        $goalCountsByDay[$kid->id] ?? collect(),
                        $weekStart,
                        $weekEnd,
                        $today,
                    ),
                ];
            }),
        ];
    }

    private function memberDays(
        string $type,
        Collection $progressByDay,
        Carbon $weekStart,
        Carbon $weekEnd,
        Carbon $today,
    ): array {
        $days = [];
        $cursor = $weekStart->copy()->startOfDay();

        while ($cursor->lte($weekEnd)) {
            $date = $cursor->toDateString();
            $progress = (int) ($progressByDay[$date] ?? 0);
            $isWeekend = in_array($cursor->dayOfWeek, [Carbon::SATURDAY, Carbon::SUNDAY], true);
            $isApplicable = $type !== 'weekend_boost' || $isWeekend;

            if (! $isApplicable) {
                $status = 'inactive';
            } elseif ($progress > 0) {
                $status = 'completed';
            } elseif ($cursor->isSameDay($today)) {
                $status = 'today';
            } elseif ($cursor->gt($today)) {
                $status = 'upcoming';
            } elseif ($type === 'weekly_streak' || $type === 'weekend_boost') {
                $status = 'missed';
            } else {
                $status = 'idle';
            }

            $days[] = [
                'date' => $date,
                'progress_count' => $progress,
                'status' => $status,
            ];

            $cursor->addDay();
        }

        return $days;
    }

    private function challengeMembers(Collection $members, string $challengeStatus, string $type, int $target): Collection
    {
        $memberCount = $members->count();
        $baseSlots = $memberCount > 0 ? intdiv($target, $memberCount) : 0;
        $extraSlots = $memberCount > 0 ? $target % $memberCount : 0;

        return $members->map(function (array $member, int $index) use ($challengeStatus, $type, $baseSlots, $extraSlots) {
            if (in_array($type, ['team_sprint', 'weekend_boost'], true)) {
                $member['initial_slots'] = $baseSlots + ($index < $extraSlots ? 1 : 0);
            }

            if ($member['status'] === 'in_progress'
                && $type !== 'weekly_streak'
                && in_array($challengeStatus, ['completed', 'rewarded', 'failed'], true)) {
                $member['status'] = 'failed';
            }

            return $member;
        })->values();
    }

    private function remainingPotentialDays(string $type, $endDate, Carbon $today): int
    {
        $end = Carbon::parse($endDate)->endOfDay();
        if ($today->gt($end)) {
            return 0;
        }

        $cursor = $today->copy()->startOfDay();
        $remaining = 0;
        while ($cursor->lte($end)) {
            if ($type !== 'weekend_boost') {
                $remaining++;
            } else {
                if (in_array($cursor->dayOfWeek, [Carbon::SATURDAY, Carbon::SUNDAY], true)) {
                    $remaining++;
                }
            }
            $cursor->addDay();
        }

        return $remaining;
    }
}
