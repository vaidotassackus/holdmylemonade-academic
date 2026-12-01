<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\AwardSuggestion;
use App\Models\User;
use App\Notifications\AwardSuggestedToParents;
use App\Services\FirebasePushService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AwardSuggestionsController extends Controller
{
    public function mySuggestions(Request $request)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'kid') {
            abort(403);
        }

        $items = AwardSuggestion::query()
            ->where('family_id', $user->family_id)
            ->where('child_id', $user->id)
            ->latest()
            ->get();

        return response()->json($items);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'kid') {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_lemo' => ['required', 'integer', 'min:1'],
            'image' => ['nullable', 'string', 'max:255'],
        ]);

        $suggestion = AwardSuggestion::query()->create([
            'family_id' => $user->family_id,
            'child_id' => $user->id,
            'title' => trim($data['title']),
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'price_lemo' => (int) $data['price_lemo'],
            'image' => isset($data['image']) ? trim((string) $data['image']) : null,
            'status' => 'pending',
        ]);

        try {
            $parents = User::query()
                ->where('family_id', $user->family_id)
                ->where('role', 'parent')
                ->get();

            Log::info('awards.notify.parents.suggested.attempt', [
                'child_id' => $user->id,
                'child_name' => $user->name,
                'family_id' => $user->family_id,
                'parents_count' => $parents->count(),
                'parents_emails' => $parents->pluck('email')->toArray(),
                'suggestion_id' => $suggestion->id,
                'suggestion_title' => $suggestion->title,
            ]);

            $pushService = app(FirebasePushService::class);
            $emailCount = 0;
            $pushCount = 0;
            $skippedParents = [];

            foreach ($parents as $parent) {
                $emailEnabled = $parent->notificationEnabled('reward_suggested');
                $pushEnabled = $parent->notificationEnabled('push_enabled')
                    && $parent->notificationEnabled('push_reward_suggested');

                if ($emailEnabled) {
                    $parent->notify(new AwardSuggestedToParents($suggestion->title, $user));
                    $emailCount++;
                }

                if ($pushEnabled) {
                    $pushService->sendAwardSuggestedToParent($parent, $suggestion, $user);
                    $pushCount++;
                }

                if (! $emailEnabled && ! $pushEnabled) {
                    $skippedParents[] = [
                        'id' => $parent->id,
                        'email' => $parent->email,
                    ];
                }
            }

            if ($parents->isEmpty()) {
                Log::warning('awards.notify.parents.suggested.no_parents', [
                    'child_id' => $user->id,
                    'family_id' => $user->family_id,
                    'suggestion_id' => $suggestion->id,
                ]);
            } else {
                Log::info('awards.notify.parents.suggested.sent', [
                    'parents_count' => $parents->count(),
                    'email_count' => $emailCount,
                    'push_count' => $pushCount,
                    'suggestion_id' => $suggestion->id,
                ]);
            }

            if (! empty($skippedParents)) {
                Log::info('awards.notify.parents.suggested.skipped', [
                    'suggestion_id' => $suggestion->id,
                    'skipped_count' => count($skippedParents),
                    'parents' => $skippedParents,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('awards.notify.suggested.failed', [
                'err' => $e->getMessage(),
                'suggestion_id' => $suggestion->id,
                'child_id' => $user->id,
                'family_id' => $user->family_id,
            ]);
        }

        return response()->json($suggestion, 201);
    }

    public function update(Request $request, AwardSuggestion $suggestion)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'kid') {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if ((int) $suggestion->family_id !== (int) $user->family_id || (int) $suggestion->child_id !== (int) $user->id) {
            abort(403);
        }

        $updated = DB::transaction(function () use ($request, $suggestion) {
            $locked = AwardSuggestion::query()
                ->whereKey($suggestion->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                return response()->json(['message' => 'Suggestion is not pending.'], 422);
            }

            $data = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:1000'],
                'price_lemo' => ['required', 'integer', 'min:1'],
                'image' => ['nullable', 'string', 'max:255'],
            ]);

            $locked->fill([
                'title' => trim($data['title']),
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                'price_lemo' => (int) $data['price_lemo'],
                'image' => isset($data['image']) ? trim((string) $data['image']) : null,
            ]);
            $locked->save();

            return $locked->fresh();
        });

        if ($updated instanceof \Illuminate\Http\JsonResponse) {
            return $updated;
        }

        return response()->json($updated);
    }

    public function destroy(Request $request, AwardSuggestion $suggestion)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'kid') {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        if ((int) $suggestion->family_id !== (int) $user->family_id || (int) $suggestion->child_id !== (int) $user->id) {
            abort(403);
        }

        $deleted = DB::transaction(function () use ($suggestion) {
            $locked = AwardSuggestion::query()
                ->whereKey($suggestion->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                return response()->json(['message' => 'Suggestion is not pending.'], 422);
            }

            $id = $locked->id;
            $locked->delete();

            return $id;
        });

        if ($deleted instanceof \Illuminate\Http\JsonResponse) {
            return $deleted;
        }

        return response()->json(['id' => $deleted], 200);
    }

    public function familySuggestions(Request $request)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'parent') {
            abort(403);
        }

        $items = AwardSuggestion::query()
            ->with('child:id,name')
            ->where('family_id', $user->family_id)
            ->where('status', 'pending')
            ->latest()
            ->get();

        return response()->json($items);
    }

    public function approve(Request $request, AwardSuggestion $suggestion)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'parent') {
            abort(403);
        }
        if ((int) $suggestion->family_id !== (int) $user->family_id) {
            abort(403);
        }

        $result = DB::transaction(function () use ($suggestion, $user) {
            $locked = AwardSuggestion::query()
                ->whereKey($suggestion->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                return response()->json(['message' => 'Suggestion is not pending.'], 422);
            }

            $award = Award::query()->create([
                'family_id' => $locked->family_id,
                'title' => $locked->title,
                'description' => $locked->description,
                'price_lemo' => (int) $locked->price_lemo,
                'image' => $locked->image,
                'created_by' => $user->id,
            ]);
            $award->recipients()->sync([(int) $locked->child_id]);

            $locked->status = 'approved';
            $locked->rejection_reason_code = null;
            $locked->rejection_reason = null;
            $locked->created_award_id = $award->id;
            $locked->save();

            return [
                'suggestion' => $locked->fresh(['child:id,name']),
                'award' => $award->load('recipients:id,name'),
            ];
        });

        if ($result instanceof \Illuminate\Http\JsonResponse) {
            return $result;
        }

        return response()->json($result);
    }

    public function reject(Request $request, AwardSuggestion $suggestion)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'parent') {
            abort(403);
        }
        if ((int) $suggestion->family_id !== (int) $user->family_id) {
            abort(403);
        }

        $data = $request->validate([
            'rejection_reason_code' => ['nullable', 'string', 'in:not_now,choose_another,talk_together,custom'],
            'rejection_reason' => ['nullable', 'string', 'max:280'],
        ]);
        $reasonCode = $data['rejection_reason_code'] ?? null;
        $reason = isset($data['rejection_reason'])
            ? trim((string) $data['rejection_reason'])
            : null;
        $reason = $reason !== '' ? $reason : null;

        $updated = DB::transaction(function () use ($suggestion, $reasonCode, $reason) {
            $locked = AwardSuggestion::query()
                ->whereKey($suggestion->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                return response()->json(['message' => 'Suggestion is not pending.'], 422);
            }

            $locked->status = 'rejected';
            $locked->rejection_reason_code = $reasonCode;
            $locked->rejection_reason = $reason;
            $locked->save();

            return $locked->fresh(['child:id,name']);
        });

        if ($updated instanceof \Illuminate\Http\JsonResponse) {
            return $updated;
        }

        return response()->json($updated);
    }
}
