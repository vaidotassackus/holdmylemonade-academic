<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\HasUnsubscribeLink;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RewardApprovedToChild extends Notification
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
        // Set locale based on the recipient (child)
        $locale = $notifiable->last_locale
            ?? $notifiable->family?->default_locale
            ?? config('app.locale');
        app()->setLocale($locale);

        $url = url('/awards');

        return (new MailMessage)
            ->subject(__('mail.reward_approved.subject'))
            ->greeting(__('mail.reward_approved.greeting', ['name' => $this->child->name]))
            ->line(__('mail.reward_approved.line1', [
                'title' => $this->rewardTitle,
            ]))
            ->line(__('mail.reward_approved.line2'))
            ->action(__('mail.reward_approved.action'), $url)
            ->line(__('mail.reward_approved.footer'))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)]));
    }
}
