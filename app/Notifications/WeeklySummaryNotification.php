<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\HasUnsubscribeLink;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;

class WeeklySummaryNotification extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    private array $pickedVariantTemplates = [];

    public function __construct(public User $user, public array $stats = [])
    {
        $locale = $this->user->last_locale
            ?? $this->user->family?->default_locale
            ?? config('app.locale');
        $this->locale($locale);
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        [$weekStart, $weekEnd] = $this->resolveWeekBounds();
        $rangeLabel = $this->formatWeekRange($weekStart, $weekEnd);
        $url = route('stats.web', array_filter([
            'from' => $weekStart?->toDateString(),
            'to' => $weekEnd?->toDateString(),
            'source' => 'weekly_summary_email',
        ], fn ($value) => ! empty($value)));

        $isParent = $this->user->role === 'parent';
        $isNoActivity = $this->isNoActivity();
        $subjectVariantsKey = match (true) {
            $isParent && $isNoActivity => 'mail.weekly_summary.subject_parent_inactive_variants',
            $isParent => 'mail.weekly_summary.subject_parent_active_variants',
            ! $isParent && $isNoActivity => 'mail.weekly_summary.subject_kid_inactive_variants',
            default => 'mail.weekly_summary.subject_kid_active_variants',
        };
        $introVariantsKey = $isNoActivity
            ? ($isParent
                ? 'mail.weekly_summary.no_activity_parent_variants'
                : 'mail.weekly_summary.no_activity_kid_variants')
            : ($isParent
                ? 'mail.weekly_summary.intro_parent_variants'
                : 'mail.weekly_summary.intro_kid_variants');
        $actionVariantsKey = $isParent
            ? 'mail.weekly_summary.action_parent_variants'
            : 'mail.weekly_summary.action_kid_variants';
        $weeklyInsight = is_array($this->stats['weekly_insight'] ?? null)
            ? $this->stats['weekly_insight']
            : null;
        $nextBestAction = is_array($this->stats['next_best_action'] ?? null)
            ? $this->stats['next_best_action']
            : null;

        $message = (new MailMessage)
            ->subject($this->pickWeeklyVariant($subjectVariantsKey, ['range' => $rangeLabel]))
            ->greeting(__('mail.weekly_summary.greeting', ['name' => $this->user->name]))
            ->line($this->pickWeeklyVariant($introVariantsKey));

        if ($isNoActivity) {
            if (! $nextBestAction) {
                $message->line($this->pickWeeklyVariant('mail.weekly_summary.no_activity_cta_variants'));
            }
        } else {
            if (isset($this->stats['goals_completed']) && (int) $this->stats['goals_completed'] > 0) {
                $message->line(__('mail.weekly_summary.goals_completed', ['count' => $this->stats['goals_completed']]));
            }
            if ($this->user->role === 'parent') {
                if (isset($this->stats['rewards_redeemed']) && (int) $this->stats['rewards_redeemed'] > 0) {
                    $message->line(__('mail.weekly_summary.rewards_redeemed', ['count' => $this->stats['rewards_redeemed']]));
                } elseif (isset($this->stats['goals_created']) && (int) $this->stats['goals_created'] > 0) {
                    $message->line(__('mail.weekly_summary.goals_created', ['count' => $this->stats['goals_created']]));
                }
            } else {
                if (isset($this->stats['current_streak']) && (int) $this->stats['current_streak'] > 0) {
                    $message->line(__('mail.weekly_summary.current_streak', ['count' => $this->stats['current_streak']]));
                } elseif (isset($this->stats['rewards_redeemed']) && (int) $this->stats['rewards_redeemed'] > 0) {
                    $message->line(__('mail.weekly_summary.rewards_redeemed', ['count' => $this->stats['rewards_redeemed']]));
                }
            }
        }

        if ($weeklyInsight) {
            $message
                ->line(__('mail.weekly_summary.weekly_insight_intro'))
                ->line($this->weeklyInsightTitle($weeklyInsight))
                ->line($this->weeklyInsightBody($weeklyInsight))
                ->line($this->weeklyInsightWhy($weeklyInsight));
        } elseif ($nextBestAction) {
            $message
                ->line(__('mail.weekly_summary.next_action_intro'))
                ->line($this->weeklyNextActionBody($nextBestAction));
        }

        $actionLabel = $weeklyInsight
            ? $this->weeklyInsightActionLabel($weeklyInsight)
            : ($nextBestAction
                ? $this->weeklyNextActionLabel($nextBestAction)
                : $this->pickWeeklyVariant($actionVariantsKey));
        $actionUrl = $weeklyInsight && ! empty($weeklyInsight['href'])
            ? url((string) $weeklyInsight['href'])
            : ($nextBestAction && ! empty($nextBestAction['href'])
                ? url((string) $nextBestAction['href'])
                : $url);

        return $message
            ->action($actionLabel, $actionUrl)
            ->line(__('mail.weekly_summary.footer'))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)]));
    }

    private function isNoActivity(): bool
    {
        $goalsCompleted = (int) ($this->stats['goals_completed'] ?? 0);
        $rewardsRedeemed = (int) ($this->stats['rewards_redeemed'] ?? 0);

        return ($goalsCompleted + $rewardsRedeemed) === 0;
    }

    private function resolveWeekBounds(): array
    {
        $startRaw = $this->stats['week_start'] ?? null;
        $endRaw = $this->stats['week_end'] ?? null;

        try {
            $start = $startRaw ? CarbonImmutable::parse((string) $startRaw)->startOfDay() : null;
        } catch (\Throwable) {
            $start = null;
        }

        try {
            $end = $endRaw ? CarbonImmutable::parse((string) $endRaw)->endOfDay() : null;
        } catch (\Throwable) {
            $end = null;
        }

        if ($start && $end) {
            return [$start, $end];
        }

        $fallbackEnd = CarbonImmutable::now()->subDay()->endOfDay();
        $fallbackStart = $fallbackEnd->subDays(6)->startOfDay();

        return [$fallbackStart, $fallbackEnd];
    }

    private function formatWeekRange(?CarbonImmutable $start, ?CarbonImmutable $end): string
    {
        if (! $start || ! $end) {
            return '';
        }

        return sprintf('%s - %s', $start->toDateString(), $end->toDateString());
    }

    private function pickWeeklyVariant(string $variantsKey, array $replace = []): string
    {
        $variants = __($variantsKey);
        if (! is_array($variants) || empty($variants)) {
            return __($variantsKey, $replace);
        }

        $template = $this->pickedVariantTemplates[$variantsKey]
            ??= (string) Arr::random($variants);

        if (empty($replace)) {
            return $template;
        }

        $map = [];
        foreach ($replace as $key => $value) {
            $map[':'.$key] = (string) $value;
        }

        return strtr($template, $map);
    }

    private function weeklyNextActionBody(array $action): string
    {
        return match ($action['type'] ?? '') {
            'review_pending_redemption' => __('mail.weekly_summary.next_action_body_review_pending_redemption', [
                'title' => $action['award_title'] ?? __('mail.weekly_summary.next_action_fallback_reward'),
            ]),
            'review_pending_suggestion' => __('mail.weekly_summary.next_action_body_review_pending_suggestion', [
                'title' => $action['award_title'] ?? __('mail.weekly_summary.next_action_fallback_reward'),
            ]),
            'review_pending_goal' => __('mail.weekly_summary.next_action_body_review_pending_goal', [
                'title' => $action['goal_title'] ?? __('mail.weekly_summary.next_action_fallback_goal'),
            ]),
            'create_small_reward' => __('mail.weekly_summary.next_action_body_create_small_reward'),
            'redeem_first_reward' => __('mail.weekly_summary.next_action_body_redeem_first_reward', [
                'title' => $action['reward_title'] ?? __('mail.weekly_summary.next_action_fallback_reward'),
            ]),
            default => __('mail.weekly_summary.next_action_body_create_easy_goal'),
        };
    }

    private function weeklyNextActionLabel(array $action): string
    {
        return match ($action['type'] ?? '') {
            'review_pending_redemption' => __('mail.weekly_summary.next_action_action_review_pending_redemption'),
            'review_pending_suggestion' => __('mail.weekly_summary.next_action_action_review_pending_suggestion'),
            'review_pending_goal' => __('mail.weekly_summary.next_action_action_review_pending_goal'),
            'create_small_reward' => __('mail.weekly_summary.next_action_action_create_small_reward'),
            'redeem_first_reward' => __('mail.weekly_summary.next_action_action_redeem_first_reward'),
            default => __('mail.weekly_summary.next_action_action_create_easy_goal'),
        };
    }

    private function weeklyInsightTitle(array $insight): string
    {
        return match ($insight['type'] ?? '') {
            'approval_bottleneck' => __('mail.weekly_summary.weekly_insight_title_approval_bottleneck'),
            'reward_gap' => __('mail.weekly_summary.weekly_insight_title_reward_gap'),
            'low_momentum' => __('mail.weekly_summary.weekly_insight_title_low_momentum'),
            'first_win_ready' => __('mail.weekly_summary.weekly_insight_title_first_win_ready'),
            'reward_ready' => __('mail.weekly_summary.weekly_insight_title_reward_ready'),
            default => __('mail.weekly_summary.next_action_intro'),
        };
    }

    private function weeklyInsightBody(array $insight): string
    {
        return match ($insight['type'] ?? '') {
            'approval_bottleneck' => __('mail.weekly_summary.weekly_insight_body_approval_bottleneck', [
                'count' => (int) ($insight['pending_total'] ?? 0),
            ]),
            'reward_gap' => __('mail.weekly_summary.weekly_insight_body_reward_gap', [
                'goals' => (int) ($insight['goals_completed'] ?? 0),
                'rewards' => (int) ($insight['rewards_redeemed'] ?? 0),
            ]),
            'low_momentum' => __('mail.weekly_summary.weekly_insight_body_low_momentum'),
            'first_win_ready' => __('mail.weekly_summary.weekly_insight_body_first_win_ready', [
                'goals' => (int) ($insight['goals_completed'] ?? 0),
            ]),
            'reward_ready' => __('mail.weekly_summary.weekly_insight_body_reward_ready', [
                'title' => $insight['reward_title'] ?? __('mail.weekly_summary.next_action_fallback_reward'),
                'price' => (int) ($insight['reward_price_lemo'] ?? 0),
            ]),
            default => __('mail.weekly_summary.next_action_intro'),
        };
    }

    private function weeklyInsightWhy(array $insight): string
    {
        return match ($insight['type'] ?? '') {
            'approval_bottleneck' => __('mail.weekly_summary.weekly_insight_why_approval_bottleneck'),
            'reward_gap' => __('mail.weekly_summary.weekly_insight_why_reward_gap'),
            'low_momentum' => __('mail.weekly_summary.weekly_insight_why_low_momentum'),
            'first_win_ready' => __('mail.weekly_summary.weekly_insight_why_first_win_ready'),
            'reward_ready' => __('mail.weekly_summary.weekly_insight_why_reward_ready'),
            default => __('mail.weekly_summary.footer'),
        };
    }

    private function weeklyInsightActionLabel(array $insight): string
    {
        return match ($insight['cta_type'] ?? '') {
            'review_pending_redemption' => __('mail.weekly_summary.next_action_action_review_pending_redemption'),
            'review_pending_suggestion' => __('mail.weekly_summary.next_action_action_review_pending_suggestion'),
            'review_pending_goal' => __('mail.weekly_summary.next_action_action_review_pending_goal'),
            'create_small_reward' => __('mail.weekly_summary.next_action_action_create_small_reward'),
            'redeem_first_reward' => __('mail.weekly_summary.next_action_action_redeem_first_reward'),
            default => __('mail.weekly_summary.next_action_action_create_easy_goal'),
        };
    }
}
