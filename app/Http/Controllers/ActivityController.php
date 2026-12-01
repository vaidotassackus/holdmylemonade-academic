<?php

namespace App\Http\Controllers;

use App\Models\AchievementBadge;
use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\AwardSuggestion;
use App\Models\Goal;
use App\Models\GoalPraise;
use App\Models\StreakBadge;
use App\Models\StreakFreeze;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WeeklyChallenge;
use App\Support\AvatarManager;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    /**
     * Get family activity feed
     */
    public function feed(Request $request)
    {
        $user = $request->user();

        if (! $user || ! $user->family_id) {
            return response()->json(['activities' => []]);
        }

        $activities = [];
        $familyId = $user->family_id;
        $kids = User::where('family_id', $familyId)
            ->where('role', 'kid')
            ->get(['id', 'name', 'role', 'avatar_path'])
            ->keyBy('id');

        // Get recent goals (created, completed, approved)
        $goals = Goal::where('family_id', $familyId)
            ->select(['id', 'child_id', 'approved_by', 'family_id', 'origin', 'scheduled_goal_id', 'title', 'target_lemo', 'completed_at', 'approved_at', 'updated_at'])
            ->with(['child:id,name,role,avatar_path'])
            ->where(function ($q) {
                $q->whereNotNull('completed_at')
                    ->orWhereNotNull('approved_at');
            })
            ->orderBy('updated_at', 'desc')
            ->limit(50)
            ->get();

        $approvers = User::query()
            ->whereIn('id', $goals->pluck('approved_by')->filter()->unique()->values())
            ->get(['id', 'name', 'avatar_path'])
            ->keyBy('id');
        $praisedGoalIds = $user->role === 'parent'
            ? GoalPraise::query()
                ->where('family_id', $familyId)
                ->where('parent_id', $user->id)
                ->pluck('goal_id')
                ->map(fn ($goalId) => (int) $goalId)
                ->all()
            : [];

        foreach ($goals as $goal) {
            // Goal completed
            if ($goal->completed_at && $goal->child) {
                $activities[] = [
                    'type' => 'goal_completed',
                    'timestamp' => $goal->completed_at,
                    'user' => [
                        'id' => $goal->child->id,
                        'name' => $goal->child->name,
                        'role' => $goal->child->role,
                        'avatar_url' => AvatarManager::url($goal->child->avatar_path ?? null),
                    ],
                    'data' => [
                        'goal_id' => (int) $goal->id,
                        'goal_title' => $goal->title,
                        'lemo_amount' => $goal->target_lemo,
                        'praised_by_viewer' => in_array((int) $goal->id, $praisedGoalIds, true),
                    ],
                ];
            }

            // Goal approved
            if ($goal->approved_at && $goal->child) {
                $approver = $goal->approved_by ? $approvers->get($goal->approved_by) : null;
                $isScheduled = $goal->origin === Goal::ORIGIN_SCHEDULED;
                $activities[] = [
                    'type' => $isScheduled ? 'scheduled_goal_started' : 'goal_approved',
                    'timestamp' => $goal->approved_at,
                    'user' => $isScheduled
                        ? [
                            'id' => $goal->child->id,
                            'name' => $goal->child->name,
                            'role' => $goal->child->role,
                            'avatar_url' => AvatarManager::url($goal->child->avatar_path ?? null),
                        ]
                        : [
                            'id' => $approver ? $approver->id : null,
                            'name' => $approver ? $approver->name : 'Parent',
                            'role' => 'parent',
                            'avatar_url' => AvatarManager::url($approver?->avatar_path ?? null),
                        ],
                    'data' => [
                        'goal_id' => (int) $goal->id,
                        'scheduled_goal_id' => $goal->scheduled_goal_id ? (int) $goal->scheduled_goal_id : null,
                        'goal_title' => $goal->title,
                        'kid_id' => (int) $goal->child->id,
                        'kid_name' => $goal->child->name,
                        'lemo_amount' => $goal->target_lemo,
                    ],
                ];
            }
        }

        // Get recently created goals (pending approval)
        $recentGoals = Goal::where('family_id', $familyId)
            ->select(['id', 'child_id', 'family_id', 'title', 'target_lemo', 'status', 'created_at'])
            ->where('status', 'pending')
            ->with(['child:id,name,role,avatar_path'])
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        foreach ($recentGoals as $goal) {
            if ($goal->child) {
                $activities[] = [
                    'type' => 'goal_created',
                    'timestamp' => $goal->created_at,
                    'user' => [
                        'id' => $goal->child->id,
                        'name' => $goal->child->name,
                        'role' => $goal->child->role,
                        'avatar_url' => AvatarManager::url($goal->child->avatar_path ?? null),
                    ],
                    'data' => [
                        'goal_id' => (int) $goal->id,
                        'goal_title' => $goal->title,
                        'lemo_amount' => $goal->target_lemo,
                    ],
                ];
            }
        }

        // Get new family members (last 30 days)
        $newMembers = User::where('family_id', $familyId)
            ->where('created_at', '>=', Carbon::now()->subDays(30))
            ->orderBy('created_at', 'desc')
            ->get(['id', 'name', 'role', 'avatar_path', 'created_at']);

        foreach ($newMembers as $member) {
            $activities[] = [
                'type' => 'member_joined',
                'timestamp' => $member->created_at,
                'user' => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'role' => $member->role,
                    'avatar_url' => AvatarManager::url($member->avatar_path ?? null),
                ],
                'data' => [],
            ];
        }

        if ($kids->isNotEmpty()) {
            $achievementBadges = AchievementBadge::query()
                ->visible()
                ->whereIn('user_id', $kids->keys()->all())
                ->orderBy('earned_at', 'desc')
                ->limit(20)
                ->get(['id', 'user_id', 'badge_type', 'badge_tier', 'earned_at']);

            foreach ($achievementBadges as $badge) {
                $kid = $kids->get($badge->user_id);
                if (! $kid) {
                    continue;
                }

                $activities[] = [
                    'type' => 'badge_earned',
                    'timestamp' => $badge->earned_at,
                    'user' => [
                        'id' => $kid->id,
                        'name' => $kid->name,
                        'role' => $kid->role,
                        'avatar_url' => AvatarManager::url($kid->avatar_path ?? null),
                    ],
                    'data' => [
                        'badge_kind' => 'achievement',
                        'badge_type' => $badge->badge_type,
                        'badge_tier' => $badge->badge_tier,
                    ],
                ];
            }

            $streakBadges = StreakBadge::whereIn('user_id', $kids->keys()->all())
                ->orderBy('earned_at', 'desc')
                ->limit(20)
                ->get(['id', 'user_id', 'badge_type', 'badge_value', 'earned_at']);

            foreach ($streakBadges as $badge) {
                $kid = $kids->get($badge->user_id);
                if (! $kid) {
                    continue;
                }

                $activities[] = [
                    'type' => 'badge_earned',
                    'timestamp' => $badge->earned_at,
                    'user' => [
                        'id' => $kid->id,
                        'name' => $kid->name,
                        'role' => $kid->role,
                        'avatar_url' => AvatarManager::url($kid->avatar_path ?? null),
                    ],
                    'data' => [
                        'badge_kind' => 'streak',
                        'badge_type' => $badge->badge_type,
                        'badge_value' => $badge->badge_value,
                    ],
                ];
            }
        }

        // Get award redemptions
        $redemptions = AwardRedemption::where('family_id', $familyId)
            ->select([
                'id',
                'child_id',
                'award_id',
                'family_id',
                'status',
                'rejection_reason_code',
                'rejection_reason',
                'created_at',
                'updated_at',
            ])
            ->with(['child:id,name,avatar_path', 'award:id,title,price_lemo'])
            ->orderBy('created_at', 'desc')
            ->limit(30)
            ->get();

        foreach ($redemptions as $redemption) {
            if ($redemption->child && $redemption->award) {
                $type = match ($redemption->status) {
                    'approved' => 'award_approved',
                    'delivered' => 'award_delivered',
                    'rejected' => 'award_rejected',
                    default => 'award_redeemed',
                };

                $activities[] = [
                    'type' => $type,
                    'timestamp' => $redemption->updated_at,
                    'user' => [
                        'id' => $redemption->child->id,
                        'name' => $redemption->child->name,
                        'role' => 'kid',
                        'avatar_url' => AvatarManager::url($redemption->child->avatar_path ?? null),
                    ],
                    'data' => [
                        'redemption_id' => (int) $redemption->id,
                        'award_id' => (int) $redemption->award->id,
                        'award_title' => $redemption->award->title,
                        'lemo_cost' => $redemption->award->price_lemo ?? 0,
                        'rejection_reason_code' => $redemption->rejection_reason_code,
                        'rejection_reason' => $redemption->rejection_reason,
                    ],
                ];
            }
        }

        $awardSuggestions = AwardSuggestion::query()
            ->where('family_id', $familyId)
            ->whereIn('status', ['approved', 'rejected'])
            ->with('child:id,name,role,avatar_path')
            ->latest('updated_at')
            ->limit(30)
            ->get([
                'id',
                'family_id',
                'child_id',
                'title',
                'price_lemo',
                'status',
                'created_award_id',
                'rejection_reason_code',
                'rejection_reason',
                'updated_at',
            ]);

        foreach ($awardSuggestions as $suggestion) {
            if (! $suggestion->child) {
                continue;
            }

            $activities[] = [
                'type' => $suggestion->status === 'approved'
                    ? 'award_suggestion_approved'
                    : 'award_suggestion_rejected',
                'timestamp' => $suggestion->updated_at,
                'user' => [
                    'id' => $suggestion->child->id,
                    'name' => $suggestion->child->name,
                    'role' => $suggestion->child->role,
                    'avatar_url' => AvatarManager::url($suggestion->child->avatar_path ?? null),
                ],
                'data' => [
                    'suggestion_id' => (int) $suggestion->id,
                    'award_id' => $suggestion->created_award_id ? (int) $suggestion->created_award_id : null,
                    'award_title' => $suggestion->title,
                    'lemo_cost' => (int) $suggestion->price_lemo,
                    'rejection_reason_code' => $suggestion->rejection_reason_code,
                    'rejection_reason' => $suggestion->rejection_reason,
                ],
            ];
        }

        $praises = GoalPraise::query()
            ->where('family_id', $familyId)
            ->with([
                'parent:id,name,role,avatar_path',
                'child:id,name,role,avatar_path',
                'goal:id,title',
            ])
            ->latest()
            ->limit(30)
            ->get();

        foreach ($praises as $praise) {
            if (! $praise->parent || ! $praise->child || ! $praise->goal) {
                continue;
            }

            $activities[] = [
                'type' => 'goal_praised',
                'timestamp' => $praise->created_at,
                'user' => [
                    'id' => $praise->parent->id,
                    'name' => $praise->parent->name,
                    'role' => $praise->parent->role,
                    'avatar_url' => AvatarManager::url($praise->parent->avatar_path ?? null),
                ],
                'data' => [
                    'praise_id' => (int) $praise->id,
                    'praise_type' => $praise->message_key,
                    'kid_id' => (int) $praise->child->id,
                    'kid_name' => $praise->child->name,
                    'goal_id' => (int) $praise->goal->id,
                    'goal_title' => $praise->goal->title,
                ],
            ];
        }

        // Get recently created awards
        $awards = Award::where('family_id', $familyId)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get(['id', 'title', 'price_lemo', 'created_at']);

        foreach ($awards as $award) {
            $activities[] = [
                'type' => 'award_created',
                'timestamp' => $award->created_at,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name ?? 'Parent',
                    'role' => $user->role ?? 'parent',
                    'avatar_url' => AvatarManager::url($user->avatar_path ?? null),
                ],
                'data' => [
                    'award_id' => (int) $award->id,
                    'award_title' => $award->title,
                    'lemo_cost' => $award->price_lemo,
                ],
            ];
        }

        // Weekly challenges rewarded
        // One reward event is represented by three challenge rows (templates), so dedupe by week range.
        // Feed entries should be attributed to kids, because reward is credited per kid.
        $challengeRewards = WeeklyChallenge::where('family_id', $familyId)
            ->whereNotNull('rewarded_at')
            ->orderBy('rewarded_at', 'desc')
            ->limit(30)
            ->get(['rewarded_at', 'reward_per_kid', 'start_date', 'end_date'])
            ->unique(function (WeeklyChallenge $reward) {
                return ($reward->start_date?->format('Y-m-d') ?? '')
                    .'|'
                    .($reward->end_date?->format('Y-m-d') ?? '');
            })
            ->values();

        foreach ($challengeRewards as $reward) {
            foreach ($kids as $kid) {
                $activities[] = [
                    'type' => 'weekly_challenges_rewarded',
                    'timestamp' => $reward->rewarded_at,
                    'user' => [
                        'id' => $kid->id,
                        'name' => $kid->name,
                        'role' => $kid->role,
                        'avatar_url' => AvatarManager::url($kid->avatar_path ?? null),
                    ],
                    'data' => [
                        'lemo_amount' => (int) $reward->reward_per_kid,
                        'week_start' => $reward->start_date?->format('Y-m-d'),
                        'week_end' => $reward->end_date?->format('Y-m-d'),
                    ],
                ];
            }
        }

        // Lemo gifts from parents to kids
        if ($kids->isNotEmpty()) {
            $lemoGifts = WalletTransaction::whereIn('user_id', $kids->keys()->all())
                ->where('amount', '>', 0)
                ->where('created_at', '>=', Carbon::now()->subDays(30))
                ->where(function ($q) {
                    // Match gift reasons (default or custom)
                    $q->where('meta->type', 'lemo_gift')
                        ->orWhere('reason', 'family.lemo_gift_default_reason')
                        ->orWhere('reason', 'LIKE', 'Gift%')
                        ->orWhere('reason', 'LIKE', 'Dovana%')  // Lithuanian
                        ->orWhere('reason', 'LIKE', 'Geschenk%'); // German
                })
                ->orderBy('created_at', 'desc')
                ->limit(20)
                ->get(['id', 'user_id', 'amount', 'reason', 'created_at']);

            foreach ($lemoGifts as $gift) {
                $kid = $kids->get($gift->user_id);
                if (! $kid) {
                    continue;
                }

                $activities[] = [
                    'type' => 'lemo_gift',
                    'timestamp' => $gift->created_at,
                    'user' => [
                        'id' => $kid->id,
                        'name' => $kid->name,
                        'role' => 'kid',
                        'avatar_url' => AvatarManager::url($kid->avatar_path ?? null),
                    ],
                    'data' => [
                        'lemo_amount' => $gift->amount,
                        'reason' => $gift->reason,
                    ],
                ];
            }
        }

        // Goal reopen events from parents. Reopen may create both completion and streak bonus reversals;
        // show one feed item per reopened goal and sum related reversals created in the same moment.
        if ($kids->isNotEmpty()) {
            $goalReversalTransactions = WalletTransaction::whereIn('user_id', $kids->keys()->all())
                ->where('amount', '<', 0)
                ->where('created_at', '>=', Carbon::now()->subDays(30))
                ->orderBy('created_at', 'desc')
                ->limit(100)
                ->get(['id', 'user_id', 'amount', 'reason', 'created_by', 'meta', 'created_at']);

            $goalCompletionReversals = $goalReversalTransactions
                ->filter(fn (WalletTransaction $transaction) => (string) (($transaction->meta ?? [])['type'] ?? '') === 'goal_completion_reversal')
                ->values();

            if ($goalCompletionReversals->isNotEmpty()) {
                $reopenedGoalIds = $goalCompletionReversals
                    ->map(fn (WalletTransaction $transaction) => (int) (($transaction->meta ?? [])['goal_id'] ?? 0))
                    ->filter()
                    ->unique()
                    ->values();

                $reopenedGoals = Goal::whereIn('id', $reopenedGoalIds)
                    ->where('family_id', $familyId)
                    ->get(['id', 'title', 'family_id'])
                    ->keyBy('id');

                $reopenActors = User::whereIn('id', $goalCompletionReversals->pluck('created_by')->filter()->unique()->values())
                    ->get(['id', 'name', 'role', 'avatar_path'])
                    ->keyBy('id');

                foreach ($goalCompletionReversals as $reversal) {
                    $kid = $kids->get($reversal->user_id);
                    if (! $kid) {
                        continue;
                    }

                    $goalId = (int) (($reversal->meta ?? [])['goal_id'] ?? 0);
                    $goal = $goalId ? $reopenedGoals->get($goalId) : null;
                    $actor = $reversal->created_by ? $reopenActors->get($reversal->created_by) : null;
                    $windowStart = $reversal->created_at->copy()->subSeconds(10);
                    $windowEnd = $reversal->created_at->copy()->addSeconds(10);

                    $relatedReversals = $goalReversalTransactions->filter(function (WalletTransaction $transaction) use ($goalId, $reversal, $windowStart, $windowEnd) {
                        $meta = is_array($transaction->meta) ? $transaction->meta : [];
                        $type = (string) ($meta['type'] ?? '');

                        return $transaction->user_id === $reversal->user_id
                            && (int) ($meta['goal_id'] ?? 0) === $goalId
                            && in_array($type, ['goal_completion_reversal', 'streak_bonus_reversal'], true)
                            && $transaction->created_at
                            && $transaction->created_at->greaterThanOrEqualTo($windowStart)
                            && $transaction->created_at->lessThanOrEqualTo($windowEnd);
                    });

                    $goalTitle = $goal?->title;
                    if (! $goalTitle && $reversal->reason) {
                        $goalTitle = trim((string) preg_replace('/^Goal completion reversed:\s*/', '', $reversal->reason));
                    }

                    $activities[] = [
                        'type' => 'goal_reopened',
                        'timestamp' => $reversal->created_at,
                        'user' => [
                            'id' => $actor?->id,
                            'name' => $actor?->name ?? 'Parent',
                            'role' => $actor?->role ?? 'parent',
                            'avatar_url' => AvatarManager::url($actor?->avatar_path ?? null),
                        ],
                        'data' => [
                            'transaction_id' => (int) $reversal->id,
                            'goal_id' => $goalId,
                            'goal_title' => $goalTitle ?: 'Goal',
                            'kid_id' => (int) $kid->id,
                            'kid_name' => $kid->name,
                            'lemo_amount' => abs((int) $relatedReversals->sum('amount')),
                        ],
                    ];
                }
            }
        }

        // Streak freeze usage (kid events)
        if ($kids->isNotEmpty()) {
            $freezeEvents = StreakFreeze::whereIn('user_id', $kids->keys()->all())
                ->orderBy('created_at', 'desc')
                ->limit(20)
                ->get(['id', 'user_id', 'freeze_date', 'created_at']);

            foreach ($freezeEvents as $freezeEvent) {
                $kid = $kids->get($freezeEvent->user_id);
                if (! $kid) {
                    continue;
                }

                $activities[] = [
                    'type' => 'streak_freeze_used',
                    'timestamp' => $freezeEvent->created_at ?? $freezeEvent->freeze_date,
                    'user' => [
                        'id' => $kid->id,
                        'name' => $kid->name,
                        'role' => $kid->role,
                        'avatar_url' => AvatarManager::url($kid->avatar_path ?? null),
                    ],
                    'data' => [
                        'freeze_date' => $freezeEvent->freeze_date?->format('Y-m-d'),
                    ],
                ];
            }
        }

        foreach ($activities as &$activity) {
            $entityId = data_get($activity, 'data.praise_id')
                ?? data_get($activity, 'data.redemption_id')
                ?? data_get($activity, 'data.suggestion_id')
                ?? data_get($activity, 'data.goal_id')
                ?? data_get($activity, 'data.award_id')
                ?? data_get($activity, 'data.transaction_id')
                ?? data_get($activity, 'user.id')
                ?? 'family';
            $timestamp = $activity['timestamp'] instanceof \DateTimeInterface
                ? $activity['timestamp']->format(DATE_ATOM)
                : (string) $activity['timestamp'];

            $activity['id'] = implode(':', [
                $activity['type'],
                $entityId,
                substr(sha1($timestamp), 0, 12),
            ]);
        }
        unset($activity);

        // Sort all activities by timestamp (newest first)
        usort($activities, function ($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });

        // Limit to 30 most recent
        $activities = array_slice($activities, 0, 30);

        return response()->json(['activities' => $activities]);
    }
}
