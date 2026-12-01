<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\GoalCompletedToParents;
use App\Notifications\GoalProposedToParents;
use App\Services\DailyGoalMomentumService;
use App\Services\FamilyMilestoneService;
use App\Services\FirebasePushService;
use App\Services\StreakService;
use App\Services\WalletService;
use App\Support\AvatarManager;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class GoalsController extends Controller
{
    public function index(Request $request)
    {
        return $this->listWeb($request);
    }

    public function listWeb(Request $request)
    {
        try {
            $user = $request->user();
            if (! $user || ! $user->id || ! $user->family_id) {
                return response()->json([], 200);
            }

            $hasAvatarPath = Schema::hasColumn('users', 'avatar_path');
            $childSelect = $hasAvatarPath ? 'id,name,avatar_path' : 'id,name';

            $baseQuery = Goal::query()
                ->where('family_id', $user->family_id)
                ->whereNotIn('status', ['archived']);

            if ($user->role === 'kid') {
                $baseQuery->where('child_id', $user->id);
            }

            if (! $this->wantsPaginatedList($request)) {
                $listQuery = (clone $baseQuery)
                    ->with(["child:{$childSelect}"]);

                if ($user->role === 'parent') {
                    $listQuery->withExists([
                        'praises as praised_by_viewer' => fn ($query) => $query->where('parent_id', $user->id),
                    ]);
                }

                $goals = $listQuery
                    ->orderByDesc('created_at')
                    ->get();

                $goals->transform(function ($g) use ($hasAvatarPath) {
                    $g->child_name = $g->child->name ?? null;
                    if ($g->child && $hasAvatarPath) {
                        $g->child->avatar_url = AvatarManager::url($g->child->avatar_path ?? null);
                    }

                    return $g;
                });

                return response()->json($goals, 200);
            }

            $tab = strtolower((string) $request->query('tab', 'active'));
            if (! in_array($tab, ['pending', 'active', 'completed', 'all'], true)) {
                $tab = 'active';
            }

            $search = trim((string) $request->query('q', ''));
            $page = max(1, (int) $request->query('page', 1));
            $requestedPerPage = (int) $request->query('per_page', $tab === 'completed' ? 24 : 120);
            $perPage = min(200, max(1, $requestedPerPage));
            $requestedChildId = (int) $request->query('child_id', 0);

            $rawCounts = (clone $baseQuery)
                ->selectRaw('status, COUNT(*) as aggregate')
                ->groupBy('status')
                ->pluck('aggregate', 'status');

            $counts = [
                'pending' => (int) ($rawCounts[Goal::STATUS_PENDING] ?? 0),
                'active' => (int) ($rawCounts[Goal::STATUS_ACTIVE] ?? 0),
                'completed' => (int) ($rawCounts[Goal::STATUS_COMPLETED] ?? 0),
            ];
            $counts['all'] = $counts['pending'] + $counts['active'] + $counts['completed'];

            $listQuery = (clone $baseQuery)
                ->with(["child:{$childSelect}"]);

            if ($tab !== 'all') {
                $listQuery->where('status', $tab);
            }

            if ($search !== '') {
                $like = '%'.$search.'%';
                $listQuery->where(function ($query) use ($like) {
                    $query->where('title', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhereHas('child', fn ($childQuery) => $childQuery->where('name', 'like', $like));
                });
            }

            $childCounts = [];
            if ($user->role !== 'kid') {
                $childCounts = (clone $listQuery)
                    ->selectRaw('child_id, COUNT(*) as aggregate')
                    ->groupBy('child_id')
                    ->pluck('aggregate', 'child_id')
                    ->mapWithKeys(fn ($count, $childId) => [(string) $childId => (int) $count])
                    ->all();
            }

            if ($user->role !== 'kid' && $requestedChildId > 0) {
                $listQuery->where('child_id', $requestedChildId);
            }

            if ($user->role === 'parent') {
                $listQuery->withExists([
                    'praises as praised_by_viewer' => fn ($query) => $query->where('parent_id', $user->id),
                ]);
            }

            $paginator = $listQuery
                ->orderByDesc('created_at')
                ->paginate($perPage, ['*'], 'page', $page);

            $items = collect($paginator->items())->map(function ($g) use ($hasAvatarPath) {
                $g->child_name = $g->child->name ?? null;
                if ($g->child && $hasAvatarPath) {
                    $g->child->avatar_url = AvatarManager::url($g->child->avatar_path ?? null);
                }

                return $g;
            })->values();

            return response()->json([
                'data' => $items,
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                    'has_more_pages' => $paginator->hasMorePages(),
                ],
                'counts' => $counts,
                'child_counts' => $childCounts,
            ], 200);
        } catch (\Throwable $e) {
            Log::error('goals.listWeb.failed', ['error' => $e->getMessage()]);

            return response()->json([
                'error' => 'Unable to load goals',
            ], 500);
        }
    }

    private function wantsPaginatedList(Request $request): bool
    {
        $value = $request->query('paginate');
        if ($value === null) {
            return false;
        }

        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower((string) $value);

        return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['where' => 'store.auth', 'message' => __('goals.errors.unauthenticated')], 401);
        }

        Log::debug('GOAL_STORE_ENTER', [
            'uid' => $user->id ?? null,
            'role' => $user->role ?? null,
            'family' => $user->family_id ?? null,
            'title' => $request->string('title')->toString(),
            'target' => $request->integer('target_lemo'),
            'has_description' => $request->filled('description'),
            'has_deadline' => $request->filled('deadline_at'),
            'child_id' => $request->input('child_id'),
        ]);

        if (! in_array($user->role, ['parent', 'kid'], true)) {
            return response()->json([
                'where' => 'store.role_check',
                'message' => __('goals.errors.forbidden'),
                'debug' => ['role' => $user->role],
            ], 403);
        }

        if (empty($user->family_id)) {
            return response()->json([
                'where' => 'store.family_check',
                'message' => __('goals.errors.forbidden'),
                'debug' => ['family_id' => $user->family_id],
            ], 403);
        }

        // tuščias deadline -> null
        if ($request->input('deadline_at') === '') {
            $request->merge(['deadline_at' => null]);
        }

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'target_lemo' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:1000'],
            'deadline_at' => ['nullable', 'date_format:Y-m-d'],
        ];

        $childInput = $request->input('child_id');
        if ($user->role === 'parent' && $childInput === 'all') {
            try {
                $data = $request->validate($rules);
            } catch (\Throwable $e) {
                return response()->json([
                    'where' => 'store.validation',
                    'message' => __('validation.failed'),
                    'errors' => method_exists($e, 'errors') ? $e->errors() : ['_general' => [$e->getMessage()]],
                ], 422);
            }

            $kids = User::where('family_id', $user->family_id)
                ->where('role', 'kid')
                ->get();

            if ($kids->isEmpty()) {
                return response()->json([
                    'where' => 'store.kids_missing',
                    'message' => __('goals.errors.invalid_child'),
                    'errors' => ['child_id' => [__('goals.errors.invalid_child')]],
                ], 422);
            }

            $familyId = $user->family_id;
            $createdBy = $user->id;
            $status = Goal::STATUS_ACTIVE;
            $approvedBy = $user->id;
            $approvedAt = now();

            $createdGoals = [];
            try {
                DB::transaction(function () use ($kids, $data, $familyId, $createdBy, $status, $approvedBy, $approvedAt, &$createdGoals) {
                    foreach ($kids as $kid) {
                        $createdGoals[] = Goal::create([
                            'family_id' => $familyId,
                            'child_id' => $kid->id,
                            'title' => $data['title'],
                            'description' => $data['description'] ?? null,
                            'target_lemo' => (int) $data['target_lemo'],
                            'progress_lemo' => 0,
                            'status' => $status,
                            'created_by' => $createdBy,
                            'approved_by' => $approvedBy,
                            'approved_at' => $approvedAt,
                            'deadline_at' => $data['deadline_at'] ?? null,
                        ]);
                    }
                });
            } catch (\Throwable $e) {
                Log::error('goals.store.failed', ['err' => $e->getMessage()]);

                return response()->json([
                    'where' => 'store.persist',
                    'message' => __('goals.errors.persist_failed'),
                ], 500);
            }

            try {
                $pushService = app(FirebasePushService::class);
                foreach ($createdGoals as $goal) {
                    $child = User::find($goal->child_id);
                    if ($child && $child->notificationEnabled('push_enabled') && $child->notificationEnabled('push_goal_created')) {
                        $locale = $child->last_locale
                            ?? $child->family?->default_locale
                            ?? config('app.locale');
                        app()->setLocale($locale);
                        $pushService->sendGoalCreatedForKid($child, $goal, $user);
                    }
                }
            } catch (\Throwable $e) {
                Log::error('goals.notify.failed', [
                    'err' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'user_id' => $user->id,
                    'family_id' => $user->family_id,
                ]);
            }

            $goals = collect($createdGoals)->map(fn (Goal $goal) => $goal->loadMissing('child:id,name'));

            return response()->json([
                'message' => __('goals.created'),
                'goals' => $goals,
            ], 201);
        }

        // tėvas privalo nurodyti vaiką
        if ($user->role === 'parent') {
            $rules['child_id'] = [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($q) => $q
                    ->where('family_id', $user->family_id)
                    ->where('role', 'kid')),
            ];
        }

        try {
            $data = $request->validate($rules);
        } catch (\Throwable $e) {
            return response()->json([
                'where' => 'store.validation',
                'message' => __('validation.failed'),
                'errors' => method_exists($e, 'errors') ? $e->errors() : ['_general' => [$e->getMessage()]],
            ], 422);
        }

        // child / family / created_by išsivedam pagal rolę
        if ($user->role === 'parent') {
            $child = User::find($data['child_id']);
            if (! $child) {
                return response()->json([
                    'where' => 'store.child_missing',
                    'message' => __('goals.errors.invalid_child'),
                ], 422);
            }
            $childId = $child->id;
            $familyId = $user->family_id;
            $createdBy = $user->id;
        } else {
            // kid
            $childId = $user->id;
            $familyId = $user->family_id;
            $createdBy = $user->id;
        }

        // --- svarbi vieta: status / approval logika ---
        // jei tikslą sukuria tėvas -> iškart ACTIVE + approved_by + approved_at
        // jei tikslą sukuria vaikas -> PENDING, kol tėvas patvirtins
        $status = $user->role === 'parent' ? Goal::STATUS_ACTIVE : Goal::STATUS_PENDING;
        $approvedBy = $user->role === 'parent' ? $user->id : null;
        $approvedAt = $user->role === 'parent' ? now() : null;

        try {
            $goal = Goal::create([
                'family_id' => $familyId,
                'child_id' => $childId,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'target_lemo' => (int) $data['target_lemo'],
                'progress_lemo' => 0,
                'status' => $status,
                'created_by' => $createdBy,
                'approved_by' => $approvedBy,
                'approved_at' => $approvedAt,
                'deadline_at' => $data['deadline_at'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error('goals.store.failed', ['err' => $e->getMessage()]);

            return response()->json([
                'where' => 'store.persist',
                'message' => __('goals.errors.persist_failed'),
            ], 500);
        }

        // notifikacijos: tėvai, jei tikslą kūrė vaikas; vaikas, jei tikslą kūrė tėvas
        try {
            $pushService = app(FirebasePushService::class);

            if ($user->role === 'kid') {
                $parents = User::where('family_id', $user->family_id)
                    ->where('role', 'parent')
                    ->get();

                Log::info('goals.notify.parents.attempt', [
                    'kid_id' => $user->id,
                    'kid_name' => $user->name,
                    'family_id' => $user->family_id,
                    'parents_count' => $parents->count(),
                    'parents_emails' => $parents->pluck('email')->toArray(),
                    'goal_id' => $goal->id,
                    'goal_title' => $goal->title,
                ]);

                $notifiedCount = 0;
                foreach ($parents as $parent) {
                    $locale = $parent->last_locale
                        ?? $parent->family?->default_locale
                        ?? config('app.locale');
                    app()->setLocale($locale);

                    // Email notification: check specific notification type
                    if ($parent->notificationEnabled('goal_created')) {
                        $parent->notify(new GoalProposedToParents($goal, $user, $locale));
                    }

                    // Push notification: check push_enabled and push_goal_created
                    if ($parent->notificationEnabled('push_enabled') && $parent->notificationEnabled('push_goal_created')) {
                        $pushService->sendGoalProposed($parent, $goal, $user);
                    }

                    $notifiedCount++;
                }

                if ($notifiedCount > 0) {
                    Log::info('goals.notify.parents.sent', [
                        'parents_count' => $notifiedCount,
                        'goal_id' => $goal->id,
                    ]);
                } else {
                    Log::warning('goals.notify.parents.no_parents', [
                        'kid_id' => $user->id,
                        'family_id' => $user->family_id,
                    ]);
                }
            }

            if ($user->role === 'parent' && $childId) {
                $child = User::find($childId);
                if ($child && $child->notificationEnabled('push_enabled') && $child->notificationEnabled('push_goal_created')) {
                    $locale = $child->last_locale
                        ?? $child->family?->default_locale
                        ?? config('app.locale');
                    app()->setLocale($locale);
                    $pushService->sendGoalCreatedForKid($child, $goal, $user);
                }
            }
        } catch (\Throwable $e) {
            Log::error('goals.notify.failed', [
                'err' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => $user->id,
                'family_id' => $user->family_id,
            ]);
        }

        return response()->json([
            'message' => __('goals.created'),
            'goal' => $goal->loadMissing('child:id,name'),
        ], 201);
    }

    public function update(Request $request, Goal $goal)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['code' => 'auth_unauth', 'message' => __('goals.errors.unauthenticated')], 401);
        }

        $canParent = $user->role === 'parent'
            && $user->family_id === $goal->family_id
            && $goal->status !== Goal::STATUS_COMPLETED;

        $canKid = $user->role === 'kid'
            && $goal->child_id === $user->id
            && $user->family_id === $goal->family_id
            && $goal->status === Goal::STATUS_PENDING;

        if (! ($canParent || $canKid)) {
            return response()->json(['code' => 'update_forbidden', 'message' => __('goals.errors.forbidden')], 403);
        }

        if ($request->input('deadline_at') === '') {
            $request->merge(['deadline_at' => null]);
        }

        $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'target_lemo' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:1000'],
            'deadline_at' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $goal->update([
            'title' => $request->input('title'),
            'target_lemo' => (int) $request->input('target_lemo'),
            'description' => $request->input('description'),
            'deadline_at' => $request->input('deadline_at'),
        ]);

        return response()->json([
            'message' => __('goals.updated'),
            'goal' => $goal->fresh()->loadMissing('child:id,name'),
        ], 200);
    }

    /**
     * KID API (jei kažkur naudojama)
     */
    public function destroy(Request $request, Goal $goal)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['code' => 'auth_unauth', 'message' => __('goals.errors.unauthenticated')], 401);
        }

        // Parents delete through the same rules as the web (any family goal
        // that is not completed), so native apps need only one endpoint.
        if ($user->role === 'parent') {
            return $this->deleteWeb($request, $goal);
        }

        if ($user->role !== 'kid') {
            return response()->json(['code' => 'kid_only', 'message' => __('goals.errors.kid_only')], 403);
        }

        if ($goal->child_id !== $user->id) {
            return response()->json(['code' => 'not_owner', 'message' => __('goals.errors.not_your_goal')], 403);
        }

        if (! in_array($goal->status, [Goal::STATUS_PENDING, Goal::STATUS_COMPLETED], true)) {
            return response()->json(['code' => 'cannot_delete', 'message' => __('goals.errors.cannot_delete')], 409);
        }

        $id = $goal->id;
        $goal->delete();

        return response()->json([
            'message' => __('goals.deleted'),
            'id' => $id,
        ], 200);
    }

    /**
     * WEB (tėvams): DELETE / POST+_method=DELETE
     * Leidžiama trinti: pending, active.
     * Jei FK trukdo, goal -> archived (fallback).
     */
    public function deleteWeb(Request $request, Goal $goal)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($user->role !== 'parent' || (int) $user->family_id !== (int) $goal->family_id) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if ($goal->status === Goal::STATUS_COMPLETED) {
            return response()->json(['message' => 'Completed goals cannot be deleted'], 422);
        }

        try {
            DB::transaction(function () use ($goal) {
                // child rows: tik jei tikrai yra lentele ir stulpelis
                if (Schema::hasTable('goal_progress') && Schema::hasColumn('goal_progress', 'goal_id')) {
                    DB::table('goal_progress')->where('goal_id', $goal->id)->delete();
                }
                if (Schema::hasTable('wallet_transactions') && Schema::hasColumn('wallet_transactions', 'goal_id')) {
                    DB::table('wallet_transactions')->where('goal_id', $goal->id)->delete();
                }
                // real delete
                $goal->delete();
            });

            return response()->json(['message' => __('goals.deleted'), 'id' => $goal->id], 200);
        } catch (QueryException $qe) {
            // FK constraint? Archyvuojam
            Log::warning('goals.deleteWeb.fk_blocked', [
                'goal_id' => $goal->id,
                'err' => $qe->getMessage(),
            ]);

            try {
                $goal->status = 'archived'; // custom būsena
                $goal->save();

                return response()->json([
                    'message' => __('goals.deleted'), // fronte vistiek nuimam kortelę
                    'id' => $goal->id,
                    'archived' => true,
                ], 200);
            } catch (\Throwable $e) {
                Log::error('goals.deleteWeb.archive_failed', ['goal_id' => $goal->id, 'err' => $e->getMessage()]);

                return response()->json(['message' => 'Delete failed'], 500);
            }
        } catch (\Throwable $e) {
            Log::error('goals.deleteWeb.failed', ['goal_id' => $goal->id, 'err' => $e->getMessage()]);

            return response()->json(['message' => 'Delete failed'], 500);
        }
    }

    public function bulkDeleteWeb(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }
        if ($user->role !== 'parent') {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $ids = $request->input('ids');

        $goals = Goal::whereIn('id', $ids)
            ->where('family_id', $user->family_id)
            ->get();

        if ($goals->count() !== count($ids)) {
            return response()->json(['message' => 'Some goals not found or not in your family'], 422);
        }

        $hasCompleted = $goals->contains(fn ($g) => $g->status === Goal::STATUS_COMPLETED);
        if ($hasCompleted) {
            return response()->json(['message' => 'Completed goals cannot be deleted'], 422);
        }

        try {
            $deleted = 0;
            DB::transaction(function () use ($goals, &$deleted) {
                foreach ($goals as $goal) {
                    if (Schema::hasTable('goal_progress') && Schema::hasColumn('goal_progress', 'goal_id')) {
                        DB::table('goal_progress')->where('goal_id', $goal->id)->delete();
                    }
                    if (Schema::hasTable('wallet_transactions') && Schema::hasColumn('wallet_transactions', 'goal_id')) {
                        DB::table('wallet_transactions')->where('goal_id', $goal->id)->delete();
                    }
                    $goal->delete();
                    $deleted++;
                }
            });

            return response()->json(['message' => 'Deleted', 'deleted' => $deleted], 200);
        } catch (QueryException $qe) {
            Log::warning('goals.bulkDeleteWeb.fk_blocked', ['err' => $qe->getMessage()]);

            return response()->json(['message' => 'Delete failed'], 500);
        } catch (\Throwable $e) {
            Log::error('goals.bulkDeleteWeb.failed', ['err' => $e->getMessage()]);

            return response()->json(['message' => 'Delete failed'], 500);
        }
    }

    public function approve(Request $request, Goal $goal)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['code' => 'auth_unauth', 'message' => __('goals.errors.unauthenticated')], 401);
        }
        if ($user->role !== 'parent') {
            return response()->json(['code' => 'parent_only', 'message' => __('goals.errors.parent_only')], 403);
        }
        if ($user->family_id !== $goal->family_id) {
            return response()->json(['code' => 'wrong_family', 'message' => __('goals.errors.wrong_family')], 403);
        }
        if (($goal->status ?? Goal::STATUS_PENDING) !== Goal::STATUS_PENDING) {
            return response()->json(['code' => 'approve_forbidden', 'message' => __('goals.errors.forbidden')], 409);
        }

        DB::transaction(function () use ($goal, $user) {
            $goal->status = Goal::STATUS_ACTIVE;
            $goal->approved_by = $user->id;
            $goal->approved_at = now();
            $goal->save();
        });

        try {
            $child = $goal->child_id ? User::find($goal->child_id) : null;
            if ($child && $child->notificationEnabled('push_enabled') && $child->notificationEnabled('push_goal_approved')) {
                $pushService = app(FirebasePushService::class);
                $locale = $child->last_locale
                    ?? $child->family?->default_locale
                    ?? config('app.locale');
                app()->setLocale($locale);
                $pushService->sendGoalApproved($child, $goal, $user);
            }
        } catch (\Throwable $e) {
            Log::error('goals.notify.approved.failed', [
                'err' => $e->getMessage(),
                'goal_id' => $goal->id,
                'child_id' => $goal->child_id,
            ]);
        }

        return response()->json([
            'message' => __('goals.approved'),
            'goal' => $goal->fresh()->loadMissing('child:id,name'),
        ], 200);
    }

    public function reopen(Request $request, Goal $goal)
    {
        $parent = $request->user();
        if (! $parent) {
            return response()->json(['code' => 'auth_unauth', 'message' => __('goals.errors.unauthenticated')], 401);
        }
        if ($parent->role !== 'parent') {
            return response()->json(['code' => 'parent_only', 'message' => __('goals.errors.parent_only')], 403);
        }
        if ($parent->family_id !== $goal->family_id) {
            return response()->json(['code' => 'wrong_family', 'message' => __('goals.errors.wrong_family')], 403);
        }

        $result = DB::transaction(function () use ($goal, $parent) {
            $lockedGoal = Goal::whereKey($goal->id)->lockForUpdate()->firstOrFail();

            if (($lockedGoal->status ?? Goal::STATUS_PENDING) !== Goal::STATUS_COMPLETED) {
                return response()->json([
                    'code' => 'only_completed',
                    'message' => __('goals.errors.only_completed_can_reopen'),
                ], 409);
            }

            $alreadyReversedIds = $this->reversedWalletTransactionIdsForGoal($lockedGoal);
            $reversibleTransactions = $this->reversibleWalletTransactionsForGoal($lockedGoal, $alreadyReversedIds);
            $transactionsByType = $reversibleTransactions->groupBy(fn (WalletTransaction $transaction) => (string) (($transaction->meta ?? [])['type'] ?? ''));

            $goalCompletionTransactions = $transactionsByType->get('goal_completion', collect());
            $streakBonusTransactions = $transactionsByType->get('streak_bonus', collect());

            $goalCompletionAmount = (int) $goalCompletionTransactions->sum('amount');
            $streakBonusAmount = (int) $streakBonusTransactions->sum('amount');
            $reversedLemo = $goalCompletionAmount + $streakBonusAmount;

            /** @var WalletService $wallet */
            $wallet = app(WalletService::class);

            if ($goalCompletionAmount > 0) {
                $wallet->debit(
                    (int) $lockedGoal->child_id,
                    $goalCompletionAmount,
                    'Goal completion reversed: '.($lockedGoal->title ?? ('#'.$lockedGoal->id)),
                    (int) $parent->id,
                    [
                        'goal_id' => (int) $lockedGoal->id,
                        'type' => 'goal_completion_reversal',
                        'reversed_type' => 'goal_completion',
                        'reversed_transaction_ids' => $goalCompletionTransactions->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    ],
                );
            }

            if ($streakBonusAmount > 0) {
                $wallet->debit(
                    (int) $lockedGoal->child_id,
                    $streakBonusAmount,
                    'Streak bonus reversed: '.($lockedGoal->title ?? ('#'.$lockedGoal->id)),
                    (int) $parent->id,
                    [
                        'goal_id' => (int) $lockedGoal->id,
                        'type' => 'streak_bonus_reversal',
                        'reversed_type' => 'streak_bonus',
                        'reversed_transaction_ids' => $streakBonusTransactions->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    ],
                );
            }

            $lockedGoal->status = Goal::STATUS_ACTIVE;
            $lockedGoal->completed_at = null;
            $lockedGoal->progress_lemo = max(0, (int) $lockedGoal->progress_lemo - $goalCompletionAmount);
            // The proof belonged to the attempt that is being taken back.
            $staleProof = $lockedGoal->getRawOriginal('proof_path');
            $lockedGoal->proof_path = null;
            $lockedGoal->save();
            DB::afterCommit(fn () => \App\Support\PrivateMedia::delete($staleProof));

            return [
                'goal' => $lockedGoal->fresh()->loadMissing('child:id,name'),
                'balance' => $wallet->getBalance((int) $lockedGoal->child_id),
                'reversed_lemo' => $reversedLemo,
            ];
        });

        if ($result instanceof \Illuminate\Http\JsonResponse) {
            return $result;
        }

        return response()->json([
            'message' => __('goals.reopened'),
            'goal' => $result['goal'],
            'balance' => $result['balance'],
            'reversed_lemo' => $result['reversed_lemo'],
        ], 200);
    }

    public function complete(Request $request, Goal $goal)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['code' => 'auth_unauth', 'message' => __('goals.errors.unauthenticated')], 401);
        }

        $isKid = $user->role === 'kid';
        $isParent = $user->role === 'parent';

        $canAccessAsKid = $isKid
            && $goal->child_id === $user->id
            && $goal->family_id === $user->family_id;

        $canAccessAsParent = $isParent
            && $goal->family_id === $user->family_id;

        if (! $canAccessAsKid && ! $canAccessAsParent) {
            return response()->json(['code' => 'complete_forbidden', 'message' => __('goals.errors.forbidden')], 403);
        }

        session()->forget(['daily_goal_momentum', 'new_badges_earned']);

        $awardedBase = 0;
        $isFirstFamilyCompletion = false;
        $result = DB::transaction(function () use ($goal, $user, &$awardedBase, &$isFirstFamilyCompletion) {
            Family::query()
                ->whereKey($goal->family_id)
                ->lockForUpdate()
                ->firstOrFail();

            $isFirstFamilyCompletion = ! app(FamilyMilestoneService::class)
                ->hasCompletedGoal((int) $goal->family_id);

            $lockedGoal = Goal::whereKey($goal->id)->lockForUpdate()->firstOrFail();

            if (($lockedGoal->status ?? Goal::STATUS_PENDING) === Goal::STATUS_COMPLETED) {
                return response()->json(['code' => 'already_completed', 'message' => __('goals.errors.already_completed')], 409);
            }

            if (($lockedGoal->status ?? Goal::STATUS_PENDING) !== Goal::STATUS_ACTIVE) {
                return response()->json(['code' => 'only_active', 'message' => __('goals.errors.only_active_can_complete')], 409);
            }

            $missing = max(0, (int) $lockedGoal->target_lemo - (int) $lockedGoal->progress_lemo);
            $awardedBase = $missing;

            if ($missing > 0) {
                $lockedGoal->progress_lemo = (int) $lockedGoal->progress_lemo + $missing;

                try {
                    /** @var WalletService $wallet */
                    $wallet = app(WalletService::class);

                    if (method_exists($wallet, 'credit')) {
                        $wallet->credit(
                            (int) $lockedGoal->child_id,
                            (int) $missing,
                            'Goal completion: '.($lockedGoal->title ?? ('#'.$lockedGoal->id)),
                            (int) $user->id,
                            [
                                'goal_id' => (int) $lockedGoal->id,
                                'granted_by' => (int) $user->id,
                                'type' => 'goal_completion',
                            ]
                        );
                    } elseif (method_exists($wallet, 'add')) {
                        $wallet->add((int) $lockedGoal->child_id, (int) $missing, 'Goal completion', ['goal_id' => (int) $lockedGoal->id]);
                    } else {
                        throw new \RuntimeException('WalletService missing credit/add method');
                    }
                } catch (\Throwable $e) {
                    Log::warning('wallet.credit.failed_fallback', [
                        'err' => $e->getMessage(),
                        'goal_id' => $lockedGoal->id,
                        'child_id' => $lockedGoal->child_id,
                    ]);

                    if (Schema::hasTable('wallet_transactions')) {
                        DB::table('wallet_transactions')->insert([
                            'user_id' => (int) $lockedGoal->child_id,
                            'amount' => (int) $missing,
                            'reason' => 'Goal completion: '.($lockedGoal->title ?? ('#'.$lockedGoal->id)),
                            'meta' => json_encode([
                                'goal_id' => (int) $lockedGoal->id,
                                'granted_by' => (int) $user->id,
                                'type' => 'goal_completion',
                                'fallback' => true,
                            ]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            $lockedGoal->status = Goal::STATUS_COMPLETED;
            $lockedGoal->completed_at = now();
            $lockedGoal->save();

            return $lockedGoal->fresh();
        });

        if ($result instanceof \Illuminate\Http\JsonResponse) {
            return $result;
        }

        $goal = $result;
        $dailyMomentum = session()->pull('daily_goal_momentum');

        try {
            $child = $goal->child_id ? User::find($goal->child_id) : null;
            $familyId = $child?->family_id ?? $goal->family_id;

            if ($child && $child->role === 'kid' && $familyId) {
                $pushService = app(FirebasePushService::class);
                $parents = User::where('family_id', $familyId)
                    ->where('role', 'parent')
                    ->get();
                $momentumParentPushSent = false;

                foreach ($parents as $parent) {
                    $locale = $parent->last_locale
                        ?? $parent->family?->default_locale
                        ?? config('app.locale');
                    app()->setLocale($locale);

                    // Email notification: check specific notification type
                    if ($parent->notificationEnabled('goal_completed')) {
                        $parent->notify(new GoalCompletedToParents($goal, $child, $locale));
                    }

                    // Push notification: check push_enabled and push_goal_completed
                    if ($parent->notificationEnabled('push_enabled') && $parent->notificationEnabled('push_goal_completed')) {
                        if ($dailyMomentum && $dailyMomentum['parent_push_due']) {
                            $pushService->sendDailyGoalMomentumToParent(
                                $parent,
                                $child,
                                $goal,
                                (bool) $dailyMomentum['badge_earned'],
                            );
                            $momentumParentPushSent = true;
                        } else {
                            $pushService->sendGoalCompleted($parent, $goal, $child);
                        }
                    }
                }

                if ($momentumParentPushSent) {
                    app(DailyGoalMomentumService::class)->markParentNotified(
                        $child,
                        (string) $dailyMomentum['completion_date'],
                    );
                }

                if (
                    $isParent
                    && $dailyMomentum
                    && $child->notificationEnabled('push_enabled')
                    && $child->notificationEnabled('push_goal_completed')
                ) {
                    $pushService->sendDailyGoalMomentumToKid(
                        $child,
                        (bool) $dailyMomentum['badge_earned'],
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::error('goals.notify.completed.failed', [
                'err' => $e->getMessage(),
                'goal_id' => $goal->id,
                'child_id' => $goal->child_id,
            ]);
        }

        $bonusAmount = 0;
        try {
            $family = $goal->family_id ? Family::find($goal->family_id) : null;
            $child = $goal->child_id ? User::find($goal->child_id) : null;

            if (
                $family
                && $child
                && $child->role === 'kid'
                && $family->hasActivePremium()
                && $family->streak_bonus_enabled
                && $awardedBase > 0
            ) {
                /** @var StreakService $streaks */
                $streaks = app(StreakService::class);
                $streakData = $streaks->getStreakData($child);
                $currentStreak = (int) ($streakData['current_streak'] ?? 0);
                $milestone = (int) ($family->streak_bonus_milestone ?? 7);

                if ($currentStreak >= $milestone) {
                    $bonusType = $family->streak_bonus_type ?? 'percent';
                    $bonusValue = (int) ($family->streak_bonus_value ?? 10);

                    if ($bonusType === 'percent') {
                        $bonusAmount = (int) ceil($awardedBase * ($bonusValue / 100));
                    } else {
                        $bonusAmount = $bonusValue;
                    }

                    if ($bonusAmount > 0) {
                        /** @var WalletService $wallet */
                        $wallet = app(WalletService::class);
                        if (method_exists($wallet, 'credit')) {
                            $wallet->credit(
                                (int) $goal->child_id,
                                (int) $bonusAmount,
                                'Streak bonus: '.($goal->title ?? ('#'.$goal->id)),
                                (int) $user->id,
                                [
                                    'goal_id' => (int) $goal->id,
                                    'base_amount' => (int) $awardedBase,
                                    'bonus_type' => $bonusType,
                                    'bonus_value' => $bonusValue,
                                    'streak_days' => $currentStreak,
                                    'type' => 'streak_bonus',
                                ]
                            );
                        } else {
                            throw new \RuntimeException('WalletService missing credit method');
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('wallet.streak_bonus.failed', [
                'err' => $e->getMessage(),
                'goal_id' => $goal->id,
                'child_id' => $goal->child_id,
            ]);

            if ($bonusAmount > 0 && Schema::hasTable('wallet_transactions')) {
                DB::table('wallet_transactions')->insert([
                    'user_id' => (int) $goal->child_id,
                    'amount' => (int) $bonusAmount,
                    'reason' => 'Streak bonus: '.($goal->title ?? ('#'.$goal->id)),
                    'meta' => json_encode([
                        'goal_id' => (int) $goal->id,
                        'base_amount' => (int) $awardedBase,
                        'type' => 'streak_bonus',
                        'fallback' => true,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        try {
            /** @var WalletService $wallet */
            $wallet = app(WalletService::class);
            if (method_exists($wallet, 'getBalance')) {
                $balance = (int) $wallet->getBalance((int) $goal->child_id);
            } else {
                throw new \RuntimeException('WalletService::getBalance not found');
            }
        } catch (\Throwable $e) {
            Log::info('wallet.getBalance.fallback', ['err' => $e->getMessage()]);
            if (Schema::hasTable('wallet_transactions')) {
                $balance = (int) DB::table('wallet_transactions')
                    ->where('user_id', (int) $goal->child_id)
                    ->sum('amount');
            } else {
                $balance = 0;
            }
        }

        // Check if any badges were earned
        $newBadges = session()->pull('new_badges_earned', []);

        return response()->json([
            'message' => __('goals.completed'),
            'goal' => $result->loadMissing('child:id,name'),
            'balance' => $balance,
            'new_badges' => $newBadges,
            'streak_bonus' => $bonusAmount,
            'is_first_family_completion' => $isFirstFamilyCompletion,
            'daily_momentum' => $dailyMomentum
                ? [
                    'reached' => true,
                    'goals_completed' => (int) $dailyMomentum['goals_completed'],
                    'child_name' => $goal->child?->name,
                    'badge_earned' => (bool) $dailyMomentum['badge_earned'],
                ]
                : null,
        ], 200);
    }

    private function reversedWalletTransactionIdsForGoal(Goal $goal): array
    {
        if (! $goal->child_id) {
            return [];
        }

        return WalletTransaction::query()
            ->where('user_id', (int) $goal->child_id)
            ->where('amount', '<', 0)
            ->get()
            ->filter(function (WalletTransaction $transaction) use ($goal) {
                $meta = is_array($transaction->meta) ? $transaction->meta : [];
                $type = (string) ($meta['type'] ?? '');

                return (int) ($meta['goal_id'] ?? 0) === (int) $goal->id
                    && in_array($type, ['goal_completion_reversal', 'streak_bonus_reversal'], true);
            })
            ->flatMap(function (WalletTransaction $transaction) {
                $meta = is_array($transaction->meta) ? $transaction->meta : [];
                $ids = $meta['reversed_transaction_ids'] ?? [];

                return is_array($ids) ? $ids : [];
            })
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function reversibleWalletTransactionsForGoal(Goal $goal, array $alreadyReversedIds)
    {
        if (! $goal->child_id) {
            return collect();
        }

        $alreadyReversedIds = array_flip($alreadyReversedIds);

        return WalletTransaction::query()
            ->where('user_id', (int) $goal->child_id)
            ->where('amount', '>', 0)
            ->get()
            ->filter(function (WalletTransaction $transaction) use ($goal, $alreadyReversedIds) {
                if (isset($alreadyReversedIds[(int) $transaction->id])) {
                    return false;
                }

                $meta = is_array($transaction->meta) ? $transaction->meta : [];
                $type = (string) ($meta['type'] ?? '');

                return (int) ($meta['goal_id'] ?? 0) === (int) $goal->id
                    && in_array($type, ['goal_completion', 'streak_bonus'], true);
            })
            ->values();
    }
}
