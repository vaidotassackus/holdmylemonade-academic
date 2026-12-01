<?php

namespace App\Services;

use App\Models\User;

class WeeklyInsightService
{
    public function forUser(User $user, array $context = []): ?array
    {
        if (! $user->family_id) {
            return null;
        }

        return match ($user->role) {
            'parent', 'adult' => $this->forParent($context),
            'kid' => $this->forKid($context),
            default => null,
        };
    }

    private function forParent(array $context): ?array
    {
        $nextBestAction = is_array($context['next_best_action'] ?? null)
            ? $context['next_best_action']
            : null;

        $goalsCompleted = (int) ($context['goals_completed'] ?? 0);
        $goalsCreated = (int) ($context['goals_created'] ?? 0);
        $rewardsRedeemed = (int) ($context['rewards_redeemed'] ?? 0);
        $pendingTotal = (int) ($context['pending_redemptions'] ?? 0)
            + (int) ($context['pending_suggestions'] ?? 0)
            + (int) ($context['pending_goals'] ?? 0);

        if ($pendingTotal > 0 && $nextBestAction && str_starts_with((string) ($nextBestAction['type'] ?? ''), 'review_pending_')) {
            return [
                'type' => 'approval_bottleneck',
                'status_key' => 'attention',
                'href' => (string) $nextBestAction['href'],
                'cta_type' => (string) $nextBestAction['type'],
                'pending_total' => $pendingTotal,
            ];
        }

        if ($goalsCompleted >= 4 && ($rewardsRedeemed * 3) < $goalsCompleted) {
            return [
                'type' => 'reward_gap',
                'status_key' => 'rewardGap',
                'href' => $this->resolveParentActionHref($nextBestAction, 'create_small_reward'),
                'cta_type' => 'create_small_reward',
                'goals_completed' => $goalsCompleted,
                'rewards_redeemed' => $rewardsRedeemed,
            ];
        }

        if ($goalsCompleted === 0 && $rewardsRedeemed === 0) {
            return [
                'type' => 'low_momentum',
                'status_key' => 'reset',
                'href' => $this->resolveParentActionHref($nextBestAction, 'create_easy_goal'),
                'cta_type' => 'create_easy_goal',
                'goals_created' => $goalsCreated,
            ];
        }

        if ($goalsCompleted > 0 && $rewardsRedeemed === 0) {
            return [
                'type' => 'first_win_ready',
                'status_key' => 'momentum',
                'href' => $this->resolveParentActionHref($nextBestAction, 'create_small_reward'),
                'cta_type' => 'create_small_reward',
                'goals_completed' => $goalsCompleted,
            ];
        }

        return null;
    }

    private function forKid(array $context): ?array
    {
        $nextBestAction = is_array($context['next_best_action'] ?? null)
            ? $context['next_best_action']
            : null;

        if (($nextBestAction['type'] ?? null) !== 'redeem_first_reward' || empty($nextBestAction['href'])) {
            return null;
        }

        return [
            'type' => 'reward_ready',
            'status_key' => 'rewardReady',
            'href' => (string) $nextBestAction['href'],
            'cta_type' => 'redeem_first_reward',
            'reward_title' => (string) ($nextBestAction['reward_title'] ?? ''),
            'reward_price_lemo' => (int) ($nextBestAction['reward_price_lemo'] ?? 0),
        ];
    }

    private function resolveParentActionHref(?array $nextBestAction, string $fallbackType): string
    {
        if ($nextBestAction && ($nextBestAction['type'] ?? null) === $fallbackType && ! empty($nextBestAction['href'])) {
            return (string) $nextBestAction['href'];
        }

        return match ($fallbackType) {
            'create_small_reward' => $this->buildPath('/awards-manage', [
                'suggestion' => 'create_lower_cost_reward',
                'recommended_cost' => 10,
                'source' => 'weekly_insight',
            ]),
            default => $this->buildPath('/family-goals', [
                'create' => 1,
                'target_lemo' => 5,
                'source' => 'weekly_insight',
            ]),
        };
    }

    private function buildPath(string $path, array $query = []): string
    {
        $filtered = array_filter($query, static fn ($value) => $value !== null && $value !== '');
        $queryString = http_build_query($filtered);

        return $queryString ? "{$path}?{$queryString}" : $path;
    }
}
