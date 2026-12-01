<?php

namespace App\Console\Commands;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\AwardSuggestion;
use App\Models\Goal;
use App\Models\Streak;
use App\Models\User;
use App\Notifications\WeeklySummaryNotification;
use App\Services\FirebasePushService;
use App\Services\NextBestActionService;
use App\Services\WeeklyInsightService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SendWeeklySummary extends Command
{
    protected $signature = 'weekly-summary:send {family_id?}';

    protected $description = 'Send weekly summary emails to users who opted in';

    public function handle(): int
    {
        $familyId = $this->argument('family_id');
        $pushService = app(FirebasePushService::class);
        $users = User::query()
            ->where(function ($query) {
                $query->whereNotNull('email')
                    ->orWhereHas('deviceTokens');
            })
            ->when($familyId, fn ($q) => $q->where('family_id', (int) $familyId))
            ->get()
            ->groupBy('family_id');
        $sent = 0;
        // Monday job should summarize the previous full week (Mon-Sun).
        $end = Carbon::now()->subDay()->endOfDay();
        $start = $end->copy()->subDays(6)->startOfDay();

        foreach ($users as $fid => $familyUsers) {
            if (! $fid) {
                continue;
            }

            $hasKids = User::where('family_id', (int) $fid)
                ->where('role', 'kid')
                ->exists();
            if (! $hasKids) {
                continue;
            }

            foreach ($familyUsers as $user) {
                $locale = $user->last_locale
                    ?? $user->family?->default_locale
                    ?? config('app.locale');
                app()->setLocale($locale);

                $stats = $this->buildStats($user, $start, $end);
                $hasActivity = ! $this->isNoActivity($stats);

                // Email notification: check weekly_summary preference
                if ($user->email && $user->notificationEnabled('weekly_summary')) {
                    $user->notify(new WeeklySummaryNotification($user, $stats));
                }

                // Push notification: check push_enabled and push_weekly_summary
                if ($user->notificationEnabled('push_enabled') && $user->notificationEnabled('push_weekly_summary')) {
                    $pushService->sendWeeklySummary($user, $hasActivity, $stats['next_best_action'] ?? null);
                }

                $sent++;
            }
        }

        $this->info("✅ Weekly summaries sent: {$sent}");

        return self::SUCCESS;
    }

    private function buildStats(User $user, Carbon $start, Carbon $end): array
    {
        $nextBestAction = app(NextBestActionService::class)->forUser($user, [
            'include_pending_actions' => true,
            'pending_source' => 'weekly_summary',
            'goal_source' => 'weekly_summary',
            'reward_source' => 'weekly_summary',
            'kid_reward_source' => 'weekly_summary',
        ]);

        if ($user->role === 'parent' && $user->family_id) {
            $familyId = $user->family_id;

            $goalsCompleted = Goal::where('family_id', $familyId)
                ->whereNotNull('completed_at')
                ->whereBetween('completed_at', [$start, $end])
                ->count();

            $goalsCreated = Goal::where('family_id', $familyId)
                ->whereBetween('created_at', [$start, $end])
                ->count();

            $awardRedemptions = AwardRedemption::where('family_id', $familyId)
                ->whereBetween('created_at', [$start, $end])
                ->count();

            $kids = User::where('family_id', $familyId)
                ->where('role', 'kid')
                ->get(['id', 'name']);

            $kidStats = $kids->map(function (User $kid) use ($start, $end) {
                $kidGoalsCompleted = Goal::where('child_id', $kid->id)
                    ->whereNotNull('completed_at')
                    ->whereBetween('completed_at', [$start, $end])
                    ->count();

                $kidGoalsCreated = Goal::where('child_id', $kid->id)
                    ->whereBetween('created_at', [$start, $end])
                    ->count();

                $kidAwardRedemptions = AwardRedemption::where('child_id', $kid->id)
                    ->whereBetween('created_at', [$start, $end])
                    ->count();

                $kidStreak = Streak::where('user_id', $kid->id)->value('current_streak') ?? 0;

                return [
                    'name' => $kid->name,
                    'goals_completed' => $kidGoalsCompleted,
                    'goals_created' => $kidGoalsCreated,
                    'rewards_redeemed' => $kidAwardRedemptions,
                    'current_streak' => (int) $kidStreak,
                ];
            })->values()->all();

            return [
                'goals_completed' => $goalsCompleted,
                'goals_created' => $goalsCreated,
                'rewards_redeemed' => $awardRedemptions,
                'week_start' => $start->toDateString(),
                'week_end' => $end->toDateString(),
                'kids' => $kidStats,
                'next_best_action' => $nextBestAction,
                'weekly_insight' => app(WeeklyInsightService::class)->forUser($user, [
                    'next_best_action' => $nextBestAction,
                    'goals_completed' => $goalsCompleted,
                    'goals_created' => $goalsCreated,
                    'rewards_redeemed' => $awardRedemptions,
                    'pending_goals' => Goal::where('family_id', $familyId)
                        ->where('status', 'pending')
                        ->count(),
                    'pending_redemptions' => AwardRedemption::where('family_id', $familyId)
                        ->where('status', 'pending')
                        ->count(),
                    'pending_suggestions' => AwardSuggestion::where('family_id', $familyId)
                        ->where('status', 'pending')
                        ->count(),
                    'approved_awards' => $this->countApprovedAwards($familyId),
                ]),
            ];
        }

        $goalsCompleted = Goal::where('child_id', $user->id)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$start, $end])
            ->count();

        $goalsCreated = Goal::where('child_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $awardRedemptions = AwardRedemption::where('child_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $currentStreak = Streak::where('user_id', $user->id)->value('current_streak') ?? 0;

        return [
            'goals_completed' => $goalsCompleted,
            'goals_created' => $goalsCreated,
            'rewards_redeemed' => $awardRedemptions,
            'current_streak' => (int) $currentStreak,
            'week_start' => $start->toDateString(),
            'week_end' => $end->toDateString(),
            'next_best_action' => $nextBestAction,
            'weekly_insight' => app(WeeklyInsightService::class)->forUser($user, [
                'next_best_action' => $nextBestAction,
                'goals_completed' => $goalsCompleted,
                'goals_created' => $goalsCreated,
                'rewards_redeemed' => $awardRedemptions,
                'current_streak' => (int) $currentStreak,
            ]),
        ];
    }

    private function isNoActivity(array $stats): bool
    {
        $goalsCompleted = (int) ($stats['goals_completed'] ?? 0);
        $rewardsRedeemed = (int) ($stats['rewards_redeemed'] ?? 0);

        return ($goalsCompleted + $rewardsRedeemed) === 0;
    }

    private function countApprovedAwards(int $familyId): int
    {
        $query = Award::query()->where('family_id', $familyId);
        if (Schema::hasColumn('awards', 'consumed_at')) {
            $query->whereNull('consumed_at');
        }

        return (clone $query)->count();
    }
}
