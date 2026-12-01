<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\HasUnsubscribeLink;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RewardRedeemedToParents extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    public function __construct(
        public string $rewardTitle,
        public User $child,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        // Set locale based on the recipient (parent)
        $locale = $notifiable->last_locale
            ?? $notifiable->family?->default_locale
            ?? config('app.locale');
        app()->setLocale($locale);

        $url = url(route('awards.parent', ['tab' => 'pending'], false));

        return (new MailMessage)
            ->subject(__('mail.reward_redeemed.subject'))
            ->greeting(__('mail.reward_redeemed.greeting'))
            ->line(__('mail.reward_redeemed.line1', [
                'child' => $this->child->name,
                'title' => $this->rewardTitle,
            ]))
            ->line(__('mail.reward_redeemed.line2'))
            ->action(__('mail.reward_redeemed.action'), $url)
            ->line(__('mail.reward_redeemed.footer'))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)]));
    }
}
