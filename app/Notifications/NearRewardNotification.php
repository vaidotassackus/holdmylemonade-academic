<?php

namespace App\Notifications;

use App\Notifications\Concerns\HasUnsubscribeLink;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NearRewardNotification extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    /**
     * @param  array<string, mixed>  $candidate  a row from RewardProgressService
     */
    public function __construct(public array $candidate) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $locale = $notifiable->last_locale
            ?? $notifiable->family?->default_locale
            ?? config('app.locale');
        $this->locale($locale);

        $isParent = $notifiable->role === 'parent';
        $ready = ! empty($this->candidate['can_redeem']);
        $block = $ready ? 'reward_ready_push' : 'near_reward_push';
        $bodyKey = 'mail.'.$block.'.'.($isParent ? 'parent' : 'kid').'_body';

        // Nothing is missing any more, so a parent needs the rewards screen to
        // hand it over, not a goal for zero Lemo.
        $href = match (true) {
            $ready && $isParent => '/awards-manage?source=reward_ready_mail',
            $ready => '/awards?source=reward_ready_mail',
            $isParent => '/family-goals?create=1&child_id='.$this->candidate['child_id']
                .'&target_lemo='.$this->candidate['remaining_lemo'].'&source=near_reward_mail',
            default => '/awards?source=near_reward_mail',
        };

        return (new MailMessage)
            ->subject(__($ready ? 'mail.reward_ready_mail.subject' : 'mail.near_reward_mail.subject', [], $locale))
            ->greeting(__('mail.near_reward_mail.greeting', [], $locale))
            ->line(__($bodyKey, [
                'child' => $this->candidate['child_name'],
                'award' => $this->candidate['award_title'],
                'remaining' => $this->candidate['remaining_lemo'],
            ], $locale))
            ->action(__($ready ? 'mail.reward_ready_mail.action' : ($isParent ? 'mail.near_reward_mail.action_parent' : 'mail.near_reward_mail.action_kid'), [], $locale), url($href))
            ->line(__('mail.near_reward_mail.footer', [], $locale))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)], $locale));
    }
}
