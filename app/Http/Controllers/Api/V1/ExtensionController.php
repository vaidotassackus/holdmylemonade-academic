<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Goal;
use App\Models\User;
use App\Services\StreakService;
use App\Services\WalletService;
use App\Support\AvatarManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ExtensionController extends Controller
{
    private const CONNECT_CACHE_PREFIX = 'extension_connect:';

    private const CONNECT_TTL_MINUTES = 10;

    public function initConnect(Request $request)
    {
        $state = Str::random(64);
        $expiresAt = now()->addMinutes(self::CONNECT_TTL_MINUTES);

        Cache::put($this->connectKey($state), [
            'status' => 'pending',
            'state' => $state,
            'created_at' => now()->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
        ], $expiresAt);

        return response()->json([
            'state' => $state,
            'expires_at' => $expiresAt->toIso8601String(),
            'connect_url' => url('/extension/connect?state='.urlencode($state)),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function pollConnect(Request $request)
    {
        $state = (string) $request->query('state', '');
        if (! $this->isValidState($state)) {
            return response()->json([
                'status' => 'invalid',
                'message' => __('app.extension.invalid_state'),
            ], 422)->header('Cache-Control', 'private, no-store');
        }

        $response = Cache::lock($this->connectKey($state).':lock', 30)->get(
            fn () => $this->consumeConnection($state)
        );

        // Another poll/approval owns this state; retry on the next poll.
        return ($response ?: response()->json(['status' => 'pending']))
            ->header('Cache-Control', 'private, no-store');
    }

    private function consumeConnection(string $state)
    {
        $key = $this->connectKey($state);
        $record = Cache::get($key);
        if (! is_array($record)) {
            return response()->json([
                'status' => 'expired',
                'message' => __('app.extension.connection_expired'),
            ], 410);
        }

        $status = (string) ($record['status'] ?? 'pending');
        if ($status === 'pending') {
            return response()->json([
                'status' => 'pending',
                'expires_at' => $record['expires_at'] ?? null,
            ]);
        }

        if ($status === 'consumed') {
            return response()->json([
                'status' => 'consumed',
                'message' => __('app.extension.connection_consumed'),
            ], 409);
        }

        if ($status !== 'approved') {
            return response()->json([
                'status' => 'invalid',
                'message' => __('app.extension.connection_invalid'),
            ], 422);
        }

        $userId = (int) ($record['user_id'] ?? 0);
        $user = $userId > 0 ? User::find($userId) : null;
        if (! $user) {
            Cache::forget($key);

            return response()->json([
                'status' => 'expired',
                'message' => __('app.extension.connection_expired'),
            ], 410);
        }

        $tokenName = 'chrome-extension-'.substr($state, 0, 8);
        $token = DB::transaction(function () use ($user, $tokenName, $key, $record) {
            $token = $user->createToken($tokenName)->plainTextToken;
            $record['status'] = 'consumed';
            $record['consumed_at'] = now()->toIso8601String();

            if (! Cache::put($key, $record, now()->addMinutes(2))) {
                throw new \RuntimeException('Unable to consume extension connection.');
            }

            return $token;
        });

        $hasAvatarPath = Schema::hasColumn('users', 'avatar_path');

        return response()->json([
            'status' => 'approved',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
                'family_id' => $user->family_id,
                'avatar_url' => $hasAvatarPath
                    ? AvatarManager::url($user->avatar_path ?? null)
                    : null,
            ],
        ]);
    }

    public function familySummary(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => __('app.extension.unauthenticated')], 401);
        }

        $hasAvatarPath = Schema::hasColumn('users', 'avatar_path');
        $kidColumns = ['id', 'name', 'username', 'email'];
        if ($hasAvatarPath) {
            $kidColumns[] = 'avatar_path';
        }

        $kids = collect();
        if ($user->role === 'parent' && $user->family_id) {
            $kids = User::where('family_id', $user->family_id)
                ->where('role', 'kid')
                ->orderBy('name')
                ->get($kidColumns)
                ->map(function ($kid) use ($hasAvatarPath) {
                    return [
                        'id' => $kid->id,
                        'name' => $kid->name,
                        'username' => $kid->username,
                        'email' => $kid->email,
                        'avatar_url' => $hasAvatarPath
                            ? AvatarManager::url($kid->avatar_path ?? null)
                            : null,
                    ];
                })
                ->values();
        }

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
                'family_id' => $user->family_id,
                'avatar_url' => $hasAvatarPath
                    ? AvatarManager::url($user->avatar_path ?? null)
                    : null,
            ],
            'kids' => $kids,
        ]);
    }

    public function metrics(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => __('app.extension.unauthenticated')], 401);
        }

        $balance = 0;
        $currentStreak = 0;

        try {
            /** @var WalletService $wallet */
            $wallet = app(WalletService::class);
            $balance = (int) $wallet->getBalance((int) $user->id);
        } catch (\Throwable $e) {
            Log::warning('extension.metrics.balance.failed', [
                'error' => $e->getMessage(),
                'user_id' => $user->id,
            ]);

            try {
                if (Schema::hasTable('wallet_transactions')) {
                    $balance = (int) DB::table('wallet_transactions')
                        ->where('user_id', (int) $user->id)
                        ->sum('amount');
                }
            } catch (\Throwable $fallbackError) {
                Log::warning('extension.metrics.balance.fallback_failed', [
                    'error' => $fallbackError->getMessage(),
                    'user_id' => $user->id,
                ]);
            }
        }

        if ($user->role === 'kid') {
            try {
                /** @var StreakService $streakService */
                $streakService = app(StreakService::class);
                $streakData = $streakService->getStreakData($user);
                $currentStreak = (int) ($streakData['current_streak'] ?? 0);
            } catch (\Throwable $e) {
                Log::warning('extension.metrics.streak.failed', [
                    'error' => $e->getMessage(),
                    'user_id' => $user->id,
                ]);
            }
        }

        return response()->json([
            'balance' => $balance,
            'current_streak' => $currentStreak,
        ]);
    }

    public function goals(Request $request)
    {
        $user = $request->user();
        if (! $user || ! $user->id || ! $user->family_id) {
            return response()->json([], 200);
        }

        try {
            $hasAvatarPath = Schema::hasColumn('users', 'avatar_path');
            $childSelect = $hasAvatarPath ? 'id,name,avatar_path' : 'id,name';

            $query = Goal::query()
                ->select([
                    'id',
                    'family_id',
                    'child_id',
                    'title',
                    'target_lemo',
                    'progress_lemo',
                    'status',
                    'created_at',
                ])
                ->where('family_id', $user->family_id)
                ->whereNotIn('status', ['archived'])
                ->with(["child:{$childSelect}"])
                ->orderByDesc('created_at');

            if ($user->role === 'kid') {
                $query->where('child_id', $user->id);
            }

            $goals = $query->get()->map(function (Goal $goal) use ($hasAvatarPath) {
                $child = $goal->child;

                return [
                    'id' => $goal->id,
                    'child_id' => $goal->child_id,
                    'title' => (string) ($goal->title ?? ''),
                    'target_lemo' => (int) ($goal->target_lemo ?? 0),
                    'progress_lemo' => (int) ($goal->progress_lemo ?? 0),
                    'status' => (string) ($goal->status ?? Goal::STATUS_PENDING),
                    'created_at' => optional($goal->created_at)->toIso8601String(),
                    'child_name' => $child?->name,
                    'child' => $child ? [
                        'id' => $child->id,
                        'name' => $child->name,
                        'avatar_url' => $hasAvatarPath
                            ? AvatarManager::url($child->avatar_path ?? null)
                            : null,
                    ] : null,
                ];
            })->values();

            return response()->json($goals, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Throwable $e) {
            Log::error('extension.goals.failed', ['error' => $e->getMessage()]);

            return response()->json([
                'error' => __('app.extension.unable_to_load_goals'),
            ], 500);
        }
    }

    public function createGoal(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => __('app.extension.unauthenticated')], 401);
        }
        if (! in_array($user->role, ['parent', 'kid'], true)) {
            return response()->json(['message' => __('app.extension.forbidden')], 403);
        }
        if (! $user->family_id) {
            return response()->json(['message' => __('app.extension.forbidden')], 403);
        }

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'target_lemo' => ['required', 'integer', 'min:1'],
        ];

        if ($user->role === 'parent') {
            $rules['child_id'] = [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('family_id', $user->family_id)
                    ->where('role', 'kid')),
            ];
        }

        $data = $request->validate($rules);

        $childId = $user->role === 'parent' ? (int) $data['child_id'] : (int) $user->id;
        $status = $user->role === 'parent' ? Goal::STATUS_ACTIVE : Goal::STATUS_PENDING;
        $approvedBy = $user->role === 'parent' ? $user->id : null;
        $approvedAt = $user->role === 'parent' ? now() : null;

        try {
            $goal = DB::transaction(function () use ($user, $childId, $data, $status, $approvedBy, $approvedAt) {
                return Goal::create([
                    'family_id' => (int) $user->family_id,
                    'child_id' => $childId,
                    'title' => (string) $data['title'],
                    'target_lemo' => (int) $data['target_lemo'],
                    'progress_lemo' => 0,
                    'status' => $status,
                    'created_by' => (int) $user->id,
                    'approved_by' => $approvedBy,
                    'approved_at' => $approvedAt,
                ]);
            });

            $goal->loadMissing('child:id,name');

            return response()->json([
                'message' => __('app.extension.goal_created'),
                'goal' => [
                    'id' => $goal->id,
                    'child_id' => $goal->child_id,
                    'title' => $goal->title,
                    'target_lemo' => (int) $goal->target_lemo,
                    'progress_lemo' => (int) $goal->progress_lemo,
                    'status' => $goal->status,
                    'child_name' => $goal->child?->name,
                ],
            ], 201);
        } catch (\Throwable $e) {
            Log::error('extension.create_goal.failed', ['error' => $e->getMessage()]);

            return response()->json(['message' => __('app.extension.server_error')], 500);
        }
    }

    public function approveGoal(Request $request, Goal $goal)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => __('app.extension.unauthenticated')], 401);
        }
        if ($user->role !== 'parent') {
            return response()->json(['message' => __('app.extension.forbidden')], 403);
        }
        if (! $user->family_id || (int) $goal->family_id !== (int) $user->family_id) {
            return response()->json(['message' => __('app.extension.forbidden')], 403);
        }
        if (($goal->status ?? Goal::STATUS_PENDING) !== Goal::STATUS_PENDING) {
            return response()->json(['message' => __('app.extension.goal_not_pending')], 409);
        }

        try {
            DB::transaction(function () use ($goal, $user) {
                $goal->status = Goal::STATUS_ACTIVE;
                $goal->approved_by = $user->id;
                $goal->approved_at = now();
                $goal->save();
            });

            $goal->loadMissing('child:id,name');

            return response()->json([
                'message' => __('app.extension.goal_approved'),
                'goal' => [
                    'id' => $goal->id,
                    'child_id' => $goal->child_id,
                    'title' => $goal->title,
                    'target_lemo' => (int) $goal->target_lemo,
                    'progress_lemo' => (int) $goal->progress_lemo,
                    'status' => $goal->status,
                    'child_name' => $goal->child?->name,
                ],
            ], 200);
        } catch (\Throwable $e) {
            Log::error('extension.approve_goal.failed', [
                'error' => $e->getMessage(),
                'goal_id' => $goal->id,
                'user_id' => $user->id,
            ]);

            return response()->json(['message' => __('app.extension.server_error')], 500);
        }
    }

    private function connectKey(string $state): string
    {
        return self::CONNECT_CACHE_PREFIX.$state;
    }

    private function isValidState(string $state): bool
    {
        return strlen($state) === 64 && ctype_alnum($state);
    }
}
