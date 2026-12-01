<?php

namespace App\Console\Commands;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\Goal;
use App\Models\PremiumSubscription;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\AdminStatisticsReportNotification;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class SendAdminStatistics extends Command
{
    protected $signature = 'admin-stats:send {period : daily|weekly|monthly}';

    protected $description = 'Send app statistics report to admin email';

    public function handle(): int
    {
        $period = strtolower((string) $this->argument('period'));
        if (! in_array($period, ['daily', 'weekly', 'monthly'], true)) {
            $this->error('Invalid period. Use one of: daily, weekly, monthly.');

            return self::FAILURE;
        }

        $adminEmail = (string) config('services.admin_notifications.email');
        if ($adminEmail === '') {
            $this->warn('ADMIN_EMAIL is not configured. Skipping admin stats report.');

            return self::SUCCESS;
        }

        [$start, $end, $periodLabel] = $this->resolveRange($period);
        [$comparisonStart, $comparisonEnd, $comparisonPeriodLabel] = $this->resolveComparisonRange($start, $end);
        $stats = $this->buildStats($start, $end);
        $comparisonStats = $this->buildStats($comparisonStart, $comparisonEnd);

        try {
            Notification::route('mail', $adminEmail)
                ->notify(new AdminStatisticsReportNotification(
                    period: $period,
                    periodLabel: $periodLabel,
                    comparisonPeriodLabel: $comparisonPeriodLabel,
                    start: $start,
                    end: $end,
                    stats: $stats,
                    comparisonStats: $comparisonStats,
                ));
        } catch (\Throwable $e) {
            Log::warning('admin_stats_notification_failed', [
                'period' => $period,
                'start' => $start->toDateTimeString(),
                'end' => $end->toDateTimeString(),
                'error' => $e->getMessage(),
            ]);

            $this->error('Failed to send admin stats report. Check logs for details.');

            return self::FAILURE;
        }

        $this->info("Admin {$period} stats sent to {$adminEmail} ({$periodLabel}).");

        return self::SUCCESS;
    }

    private function resolveRange(string $period): array
    {
        $now = CarbonImmutable::now($this->reportTimezone());

        return match ($period) {
            'daily' => $this->rangeTuple(
                $now->subDay()->startOfDay(),
                $now->subDay()->endOfDay(),
            ),
            'weekly' => $this->rangeTuple(
                $now->subDays(7)->startOfDay(),
                $now->subDay()->endOfDay(),
            ),
            'monthly' => $this->rangeTuple(
                $now->subDays(30)->startOfDay(),
                $now->subDay()->endOfDay(),
            ),
        };
    }

    private function rangeTuple(CarbonImmutable $start, CarbonImmutable $end): array
    {
        return [$start, $end, $start->toDateString().' - '.$end->toDateString()];
    }

    private function resolveComparisonRange(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $days = $start->startOfDay()->diffInDays($end->startOfDay()) + 1;
        $comparisonEnd = $start->subDay()->endOfDay();
        $comparisonStart = $comparisonEnd->subDays($days - 1)->startOfDay();

        return $this->rangeTuple($comparisonStart, $comparisonEnd);
    }

    private function buildStats(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $range = [$start->utc(), $end->utc()];

        // Every count below leaves the demo families out. They are re-seeded
        // each night, so they would otherwise add goals, rewards and three
        // "active" Premium families to every report.
        $users = fn () => User::query()->withoutDemoFamilies();
        $families = fn () => Family::query()->notDemo();
        $goals = fn () => Goal::query()->withoutDemoFamilies();
        $awards = fn () => Award::query()->withoutDemoFamilies();
        $redemptions = fn () => AwardRedemption::query()->withoutDemoFamilies();
        $subscriptions = fn () => PremiumSubscription::query()->withoutDemoFamilies();

        $newUsers = $users()->whereBetween('created_at', $range)->count();
        $newParents = $users()->where('role', 'parent')->whereBetween('created_at', $range)->count();
        $newKids = $users()->where('role', 'kid')->whereBetween('created_at', $range)->count();

        $newFamilies = $families()->whereBetween('created_at', $range)->count();

        $goalsCreated = $goals()->whereBetween('created_at', $range)->count();
        $goalsApproved = $goals()->whereNotNull('approved_at')->whereBetween('approved_at', $range)->count();
        $completedGoals = $goals()->whereBetween('completed_at', $range);
        $goalsCompleted = (clone $completedGoals)->count();
        $activeFamilies = (clone $completedGoals)
            ->whereNotNull('family_id')
            ->distinct()
            ->count('family_id');
        $activeKids = (clone $completedGoals)
            ->whereNotNull('child_id')
            ->distinct()
            ->count('child_id');

        $awardRedemptions = $redemptions()->whereBetween('created_at', $range)->count();
        $newAwards = $awards()->whereBetween('created_at', $range)->count();
        $referralsCreated = Referral::whereBetween('created_at', $range)->count();
        $referralsRewarded = Referral::whereNotNull('rewarded_at')->whereBetween('rewarded_at', $range)->count();

        $activePremiumFamilies = $subscriptions()
            ->active()
            ->distinct()
            ->count('family_id');
        $premiumStarted = $subscriptions()->whereBetween('created_at', $range)->count();

        return [
            'users' => [
                'new_total' => $newUsers,
                'new_parents' => $newParents,
                'new_kids' => $newKids,
                'total' => $users()->count(),
                'total_parents' => $users()->where('role', 'parent')->count(),
                'total_kids' => $users()->where('role', 'kid')->count(),
                'active_kids_period' => $activeKids,
            ],
            'families' => [
                'new_total' => $newFamilies,
                'total' => $families()->count(),
                'active_period' => $activeFamilies,
            ],
            'goals' => [
                'created_period' => $goalsCreated,
                'created_total' => $goals()->count(),
                'approved_period' => $goalsApproved,
                'approved_total' => $goals()->whereNotNull('approved_at')->count(),
                'completed_period' => $goalsCompleted,
                'completed_total' => $goals()->whereNotNull('completed_at')->count(),
            ],
            'awards' => [
                'new_period' => $newAwards,
                'new_total' => $awards()->count(),
            ],
            'award_redemptions' => [
                'period' => $awardRedemptions,
                'total' => $redemptions()->count(),
            ],
            'referrals' => [
                'created_period' => $referralsCreated,
                'created_total' => Referral::count(),
                'rewarded_period' => $referralsRewarded,
                'rewarded_total' => Referral::whereNotNull('rewarded_at')->count(),
            ],
            'premium' => [
                'started_period' => $premiumStarted,
                'started_total' => $subscriptions()->count(),
                'active_families_now' => $activePremiumFamilies,
            ],
        ];
    }

    private function reportTimezone(): string
    {
        return (string) config('services.admin_notifications.timezone', config('app.timezone', 'UTC'));
    }
}
