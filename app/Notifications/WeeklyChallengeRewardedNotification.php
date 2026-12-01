<?php

namespace App\Notifications;

use App\Notifications\Concerns\HasUnsubscribeLink;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class WeeklyChallengeRewardedNotification extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    public function __construct(
        public string $weekStart,
        public string $weekEnd,
        public int $rewardPerKid
    ) {}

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

        $url = url('/challenges');
        $range = Carbon::parse($this->weekStart)->format('M j')
            .' - '.Carbon::parse($this->weekEnd)->format('M j');

        return (new MailMessage)
            ->subject(__('mail.weekly_challenge_rewarded.subject'))
            ->greeting(__('mail.weekly_challenge_rewarded.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.weekly_challenge_rewarded.line1', ['range' => $range]))
            ->line(__('mail.weekly_challenge_rewarded.line2', ['lemo' => $this->rewardPerKid]))
            ->action(__('mail.weekly_challenge_rewarded.action'), $url)
            ->line(__('mail.weekly_challenge_rewarded.footer'))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)]));
    }
}
