<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\Family;
use App\Models\Goal;
use App\Models\InfinityAward;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\AvatarManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AwardsController extends Controller
{
    /**
     * Active family awards with their audience and per-child reachability.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($user->role !== 'parent') {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $hasAvatarPath = Schema::hasColumn('users', 'avatar_path');
        $childColumns = $hasAvatarPath ? ['id', 'name', 'avatar_path'] : ['id', 'name'];

        $children = User::query()
            ->select($childColumns)
            ->where('family_id', $user->family_id)
            ->where('role', 'kid')
            ->orderBy('name')
            ->get();

        $balances = WalletTransaction::query()
            ->selectRaw('user_id, SUM(amount) as balance')
            ->whereIn('user_id', $children->pluck('id'))
            ->groupBy('user_id')
            ->pluck('balance', 'user_id');

        $typicalGoalLemo = $this->typicalGoalLemo((int) $user->family_id);

        $query = Award::query()
            ->with('recipients:id,name')
            ->where('family_id', $user->family_id);

        if (Schema::hasColumn('awards', 'consumed_at')) {
            $query->whereNull('consumed_at');
        }

        $awards = $query->latest()->get();
        $duplicateCounts = $awards
            ->groupBy(fn (Award $award) => mb_strtolower(trim((string) $award->title)))
            ->map->count();

        return response()->json([
            'awards' => $awards->map(fn (Award $award) => $this->presentAward(
                $award,
                $children,
                $balances,
                $typicalGoalLemo,
                (int) ($duplicateCounts[mb_strtolower(trim((string) $award->title))] ?? 1),
            )),
            'children' => $children->map(fn (User $child) => [
                'id' => (int) $child->id,
                'name' => (string) $child->name,
                'avatar_url' => $hasAvatarPath
                    ? AvatarManager::url($child->avatar_path ?? null)
                    : null,
                'balance' => max(0, (int) ($balances[$child->id] ?? 0)),
            ])->values(),
            'typical_goal_lemo' => $typicalGoalLemo,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($user->role !== 'parent') {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $data = $this->validateAward($request, (int) $user->family_id);
        $this->ensureRecurringIsAvailable($data, (int) $user->family_id);

        $award = DB::transaction(function () use ($data, $user) {
            $infinityAward = null;
            if ($data['recurring'] ?? false) {
                $infinityAward = InfinityAward::query()->create([
                    'family_id' => $user->family_id,
                    'created_by' => $user->id,
                    'title' => trim($data['title']),
                    'description' => isset($data['description']) ? trim($data['description']) : null,
                    'price_lemo' => (int) $data['price_lemo'],
                    'image' => isset($data['image']) ? trim($data['image']) : null,
                    'is_active' => true,
                    'last_generated_at' => now(),
                ]);
            }

            $award = Award::query()->create([
                'family_id' => $user->family_id,
                'created_by' => $user->id,
                'title' => trim($data['title']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'price_lemo' => (int) $data['price_lemo'],
                'image' => isset($data['image']) ? trim($data['image']) : null,
                'infinity_award_id' => $infinityAward?->id,
            ]);

            $award->recipients()->sync($data['child_ids'] ?? []);

            return $award->load('recipients:id,name');
        });

        return response()->json($award, 201);
    }

    public function update(Request $request, Award $award): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($user->role !== 'parent') {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if ((int) $award->family_id !== (int) $user->family_id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $data = $this->validateAward($request, (int) $user->family_id);
        $this->ensureRecurringIsAvailable($data, (int) $user->family_id);

        DB::transaction(function () use ($award, $data) {
            $award->title = trim($data['title']);
            $award->description = isset($data['description']) ? trim($data['description']) : null;
            $award->price_lemo = (int) $data['price_lemo'];

            if (array_key_exists('image', $data)) {
                $award->image = $data['image'] !== null ? trim($data['image']) : null;
            }

            if (array_key_exists('recurring', $data)) {
                if ($data['recurring']) {
                    $infinityAward = $award->infinityAward ?: new InfinityAward([
                        'family_id' => $award->family_id,
                        'created_by' => $award->created_by,
                    ]);
                    $infinityAward->fill([
                        'title' => $award->title,
                        'description' => $award->description,
                        'price_lemo' => $award->price_lemo,
                        'image' => $award->image,
                        'is_active' => true,
                        'last_generated_at' => $infinityAward->last_generated_at ?: now(),
                    ]);
                    $infinityAward->save();
                    $award->infinity_award_id = $infinityAward->id;
                } elseif ($award->infinityAward) {
                    $award->infinityAward->update(['is_active' => false]);
                    $award->infinity_award_id = null;
                }
            } elseif ($award->infinityAward) {
                $award->infinityAward->update([
                    'title' => $award->title,
                    'description' => $award->description,
                    'price_lemo' => $award->price_lemo,
                    'image' => $award->image,
                ]);
            }

            $award->save();

            if (array_key_exists('child_ids', $data)) {
                $award->recipients()->sync($data['child_ids'] ?? []);
            }
        });

        return response()->json($award->fresh()->load('recipients:id,name'));
    }

    public function destroy(Award $award, Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($user->role !== 'parent') {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if ((int) $award->family_id !== (int) $user->family_id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        DB::transaction(function () use ($award) {
            if ($award->infinityAward) {
                $award->infinityAward->update(['is_active' => false]);
            }

            $award->delete();
        });

        return response()->noContent();
    }

    private function validateAward(Request $request, int $familyId): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price_lemo' => ['required', 'integer', 'min:1'],
            'image' => ['nullable', 'string', 'max:255'],
            'recurring' => ['sometimes', 'boolean'],
            'child_ids' => ['sometimes', 'nullable', 'array'],
            'child_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')->where(
                    fn ($query) => $query
                        ->where('family_id', $familyId)
                        ->where('role', 'kid')
                ),
            ],
        ]);
    }

    private function ensureRecurringIsAvailable(array $data, int $familyId): void
    {
        if (! ($data['recurring'] ?? false)) {
            return;
        }

        $family = Family::query()->find($familyId);
        if ($family?->hasActivePremium()) {
            return;
        }

        throw ValidationException::withMessages([
            'recurring' => __('app.infinity_award.premium_only'),
        ]);
    }

    private function typicalGoalLemo(int $familyId): ?int
    {
        $values = Goal::query()
            ->where('family_id', $familyId)
            ->where('target_lemo', '>', 0)
            ->orderBy('target_lemo')
            ->pluck('target_lemo')
            ->map(fn ($value) => (int) $value)
            ->values();

        if ($values->isEmpty()) {
            return null;
        }

        $middle = intdiv($values->count(), 2);
        if ($values->count() % 2 === 1) {
            return $values[$middle];
        }

        return (int) round(($values[$middle - 1] + $values[$middle]) / 2);
    }

    private function presentAward(
        Award $award,
        Collection $children,
        Collection $balances,
        ?int $typicalGoalLemo,
        int $duplicateCount,
    ): array {
        $recipientIds = $award->recipients->pluck('id')->map(fn ($id) => (int) $id);
        $eligibleChildren = $recipientIds->isEmpty()
            ? $children
            : $children->whereIn('id', $recipientIds);

        $reachability = $eligibleChildren->map(function (User $child) use ($award, $balances, $typicalGoalLemo) {
            $balance = max(0, (int) ($balances[$child->id] ?? 0));
            $remaining = max(0, (int) $award->price_lemo - $balance);

            return [
                'child_id' => (int) $child->id,
                'name' => (string) $child->name,
                'balance' => $balance,
                'remaining_lemo' => $remaining,
                'can_redeem' => $remaining === 0,
                'estimated_goals' => $typicalGoalLemo
                    ? (int) ceil($remaining / $typicalGoalLemo)
                    : null,
            ];
        })->values();

        $closest = $reachability->sortBy('remaining_lemo')->first();

        return array_merge($award->toArray(), [
            'audience' => $recipientIds->isEmpty() ? 'all' : 'selected',
            'recipient_ids' => $recipientIds->values(),
            'reachability' => $reachability,
            'economy_status' => $this->economyStatus($closest),
            'duplicate_count' => $duplicateCount,
        ]);
    }

    private function economyStatus(?array $closest): string
    {
        if (! $closest) {
            return 'unknown';
        }
        if ($closest['can_redeem']) {
            return 'ready';
        }

        $estimatedGoals = $closest['estimated_goals'];
        if ($estimatedGoals === null) {
            return 'unknown';
        }
        if ($estimatedGoals <= 5) {
            return 'near';
        }
        if ($estimatedGoals <= 20) {
            return 'long_term';
        }

        return 'too_expensive';
    }
}
