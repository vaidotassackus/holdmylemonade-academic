<?php

namespace App\Services;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\AwardSuggestion;
use App\Models\Goal;
use App\Models\User;

class NextBestActionService
{
    public function forUser(User $user, array $options = []): ?array
    {
        if (! $user->family_id) {
            return null;
        }

        return match ($user->role) {
            'kid' => $this->forKid($user, $options),
            'parent', 'adult' => $this->forParent($user, $options),
            default => null,
        };
    }

    private function forKid(User $user, array $options): ?array
    {
        $familyId = (int) $user->family_id;
        $balance = app(WalletService::class)->getBalance((int) $user->id);

        if ($balance <= 0) {
            return null;
        }

        $pendingRedemptions = AwardRedemption::query()
            ->where('family_id', $familyId)
            ->where('child_id', (int) $user->id)
            ->where('status', 'pending')
            ->count();

        if ($pendingRedemptions > 0) {
            return null;
        }

        $affordableAwardQuery = Award::query()
            ->where('family_id', $familyId)
            ->availableToChild((int) $user->id)
            ->where('price_lemo', '>', 0)
            ->where('price_lemo', '<=', $balance);

        $affordableAwardQuery->whereNull('consumed_at');

        $affordableAward = $affordableAwardQuery
            ->orderBy('price_lemo')
            ->orderBy('id')
            ->first(['id', 'title', 'price_lemo']);

        if (! $affordableAward) {
            return null;
        }

        return [
            'type' => 'redeem_first_reward',
            'reason' => 'affordable_reward_ready',
            'href' => $this->buildPath('/awards', [
                'tab' => 'shop',
                'award' => (int) $affordableAward->id,
                'source' => (string) ($options['kid_reward_source'] ?? 'dashboard_first_reward'),
            ]),
            'reward_title' => (string) ($affordableAward->title ?? ''),
            'reward_price_lemo' => (int) ($affordableAward->price_lemo ?? 0),
        ];
    }

    private function forParent(User $user, array $options): ?array
    {
        $familyId = (int) $user->family_id;
        $includePendingActions = (bool) ($options['include_pending_actions'] ?? true);
        $pendingSource = (string) ($options['pending_source'] ?? 'weekly_summary');
        $goalSource = (string) ($options['goal_source'] ?? 'dashboard_retention');
        $rewardSource = (string) ($options['reward_source'] ?? 'dashboard_retention');

        if ($includePendingActions) {
            $pendingRedemption = AwardRedemption::query()
                ->where('family_id', $familyId)
                ->where('status', 'pending')
                ->orderBy('created_at')
                ->orderBy('id')
                ->first(['id', 'award_title']);

            if ($pendingRedemption) {
                return [
                    'type' => 'review_pending_redemption',
                    'reason' => 'pending_redemption_needs_approval',
                    'href' => $this->buildPath('/awards-manage', [
                        'tab' => 'pending',
                        'redemption' => (int) $pendingRedemption->id,
                        'source' => $pendingSource,
                    ]),
                    'award_title' => (string) ($pendingRedemption->award_title ?? ''),
                ];
            }

            $pendingSuggestion = AwardSuggestion::query()
                ->where('family_id', $familyId)
                ->where('status', 'pending')
                ->orderBy('created_at')
                ->orderBy('id')
                ->first(['id', 'title']);

            if ($pendingSuggestion) {
                return [
                    'type' => 'review_pending_suggestion',
                    'reason' => 'pending_suggestion_needs_review',
                    'href' => $this->buildPath('/awards-manage', [
                        'tab' => 'suggestions',
                        'suggestion' => (int) $pendingSuggestion->id,
                        'source' => $pendingSource,
                    ]),
                    'award_title' => (string) ($pendingSuggestion->title ?? ''),
                ];
            }

            $pendingGoal = Goal::query()
                ->where('family_id', $familyId)
                ->where('status', 'pending')
                ->orderBy('created_at')
                ->orderBy('id')
                ->first(['id', 'title']);

            if ($pendingGoal) {
                return [
                    'type' => 'review_pending_goal',
                    'reason' => 'pending_goal_needs_approval',
                    'href' => $this->buildPath('/family-goals', [
                        'tab' => 'pending',
                        'goal' => (int) $pendingGoal->id,
                        'source' => $pendingSource,
                    ]),
                    'goal_title' => (string) ($pendingGoal->title ?? ''),
                ];
            }
        }

        $completedGoalsCount = Goal::query()
            ->where('family_id', $familyId)
            ->whereNotNull('completed_at')
            ->count();

        $redemptionsCount = AwardRedemption::query()
            ->where('family_id', $familyId)
            ->count();

        if ($completedGoalsCount <= 0 && $redemptionsCount <= 0) {
            return null;
        }

        $activeGoalsCount = Goal::query()
            ->where('family_id', $familyId)
            ->where('status', 'active')
            ->count();

        if ($activeGoalsCount <= 1) {
            return [
                'type' => 'create_easy_goal',
                'reason' => 'low_active_goals_after_first_win',
                'href' => $this->buildPath('/family-goals', [
                    'create' => 1,
                    'target_lemo' => 5,
                    'source' => $goalSource,
                ]),
            ];
        }

        $awardsQuery = Award::query()->where('family_id', $familyId);
        $awardsQuery->whereNull('consumed_at');

        $approvedAwardsCount = (clone $awardsQuery)->count();

        if ($approvedAwardsCount <= 1) {
            return [
                'type' => 'create_small_reward',
                'reason' => 'low_reward_variety_after_first_win',
                'href' => $this->buildPath('/awards-manage', [
                    'suggestion' => 'create_lower_cost_reward',
                    'recommended_cost' => 10,
                    'source' => $rewardSource,
                ]),
            ];
        }

        return null;
    }

    private function buildPath(string $path, array $query = []): string
    {
        $filtered = array_filter($query, static fn ($value) => $value !== null && $value !== '');
        $queryString = http_build_query($filtered);

        return $queryString ? "{$path}?{$queryString}" : $path;
    }
}
