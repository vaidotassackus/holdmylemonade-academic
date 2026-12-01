<?php

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminStatisticsReportNotification extends Notification
{
    use Queueable;

    public function __construct(
        private string $period,
        private string $periodLabel,
        private string $comparisonPeriodLabel,
        private CarbonImmutable $start,
        private CarbonImmutable $end,
        private array $stats,
        private array $comparisonStats,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $users = $this->stats['users'] ?? [];
        $families = $this->stats['families'] ?? [];
        $goals = $this->stats['goals'] ?? [];
        $awards = $this->stats['awards'] ?? [];
        $awardRedemptions = $this->stats['award_redemptions'] ?? [];
        $premium = $this->stats['premium'] ?? [];
        $referrals = $this->stats['referrals'] ?? [];
        $comparisonUsers = $this->comparisonStats['users'] ?? [];
        $comparisonFamilies = $this->comparisonStats['families'] ?? [];
        $comparisonGoals = $this->comparisonStats['goals'] ?? [];
        $comparisonAwards = $this->comparisonStats['awards'] ?? [];
        $comparisonAwardRedemptions = $this->comparisonStats['award_redemptions'] ?? [];
        $comparisonPremium = $this->comparisonStats['premium'] ?? [];
        $comparisonReferrals = $this->comparisonStats['referrals'] ?? [];

        return (new MailMessage)
            ->subject('Hold My Lemonade '.$this->titlePrefix().' stats')
            ->view('emails.admin.statistics-report', [
                'title' => 'Hold My Lemonade '.$this->titlePrefix().' stats',
                'periodLabel' => $this->periodLabel,
                'comparisonPeriodLabel' => $this->comparisonPeriodLabel,
                'comparisonCaption' => $this->comparisonCaption(),
                'start' => $this->start,
                'end' => $this->end,
                'sections' => [
                    [
                        'title' => 'Users',
                        'rows' => [
                            $this->metric('New users', $users['new_total'] ?? 0, $comparisonUsers['new_total'] ?? 0, $users['total'] ?? 0),
                            $this->metric('New parents', $users['new_parents'] ?? 0, $comparisonUsers['new_parents'] ?? 0, $users['total_parents'] ?? 0),
                            $this->metric('New kids', $users['new_kids'] ?? 0, $comparisonUsers['new_kids'] ?? 0, $users['total_kids'] ?? 0),
                            $this->metric('Active kids', $users['active_kids_period'] ?? 0, $comparisonUsers['active_kids_period'] ?? 0, null, true),
                        ],
                    ],
                    [
                        'title' => 'Families',
                        'rows' => [
                            $this->metric('New families', $families['new_total'] ?? 0, $comparisonFamilies['new_total'] ?? 0, $families['total'] ?? 0),
                            $this->metric('Active families', $families['active_period'] ?? 0, $comparisonFamilies['active_period'] ?? 0, null, true),
                        ],
                    ],
                    [
                        'title' => 'Goals',
                        'rows' => [
                            $this->metric('New goals', $goals['created_period'] ?? 0, $comparisonGoals['created_period'] ?? 0, $goals['created_total'] ?? 0),
                            $this->metric('Approved goals', $goals['approved_period'] ?? 0, $comparisonGoals['approved_period'] ?? 0, $goals['approved_total'] ?? 0),
                            $this->metric('Completed goals', $goals['completed_period'] ?? 0, $comparisonGoals['completed_period'] ?? 0, $goals['completed_total'] ?? 0, true),
                        ],
                    ],
                    [
                        'title' => 'Awards',
                        'rows' => [
                            $this->metric('Award redemptions', $awardRedemptions['period'] ?? 0, $comparisonAwardRedemptions['period'] ?? 0, $awardRedemptions['total'] ?? 0),
                            $this->metric('New awards', $awards['new_period'] ?? 0, $comparisonAwards['new_period'] ?? 0, $awards['new_total'] ?? 0),
                        ],
                    ],
                    [
                        'title' => 'Premium',
                        'rows' => [
                            $this->metric('New premium subscriptions', $premium['started_period'] ?? 0, $comparisonPremium['started_period'] ?? 0, $premium['started_total'] ?? 0),
                            $this->single('Active premium families now', $premium['active_families_now'] ?? 0),
                        ],
                    ],
                    [
                        'title' => 'Referrals',
                        'rows' => [
                            $this->metric('New referrals', $referrals['created_period'] ?? 0, $comparisonReferrals['created_period'] ?? 0, $referrals['created_total'] ?? 0),
                            $this->metric('Rewarded referrals', $referrals['rewarded_period'] ?? 0, $comparisonReferrals['rewarded_period'] ?? 0, $referrals['rewarded_total'] ?? 0),
                        ],
                    ],
                ],
            ]);
    }

    private function titlePrefix(): string
    {
        return match ($this->period) {
            'daily' => 'daily',
            'weekly' => 'weekly',
            'monthly' => 'monthly',
            default => 'periodic',
        };
    }

    private function comparisonCaption(): string
    {
        return match ($this->period) {
            'daily' => 'Previous day',
            'weekly' => 'Previous week',
            'monthly' => 'Previous 30 days',
            default => 'Previous period',
        };
    }

    private function metric(string $label, int $period, int $comparison, ?int $total, bool $colorByTrend = false): array
    {
        return [
            'label' => $label,
            'period' => $period,
            'comparison' => $comparison,
            'total' => $total,
            'show_comparison' => true,
            'show_total' => $total !== null,
            'trend' => $colorByTrend ? $this->trend($period, $comparison) : 'none',
        ];
    }

    private function trend(int $period, int $comparison): string
    {
        return match ($period <=> $comparison) {
            1 => 'increase',
            -1 => 'decrease',
            default => 'flat',
        };
    }

    private function single(string $label, int $value): array
    {
        return [
            'label' => $label,
            'period' => $value,
            'show_comparison' => false,
            'show_total' => false,
            'trend' => 'none',
        ];
    }
}
