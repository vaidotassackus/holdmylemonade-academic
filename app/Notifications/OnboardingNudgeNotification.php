<?php

namespace App\Notifications;

use App\Notifications\Concerns\HasUnsubscribeLink;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OnboardingNudgeNotification extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    /**
     * @param  string  $state  one of no_child, no_goal, no_completion
     */
    public function __construct(
        public string $state,
        public string $path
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

        $key = 'mail.onboarding_nudge.'.$this->state;

        return (new MailMessage)
            ->subject(__($key.'.subject', [], $locale))
            ->greeting(__('mail.onboarding_nudge.greeting', [], $locale))
            ->line(__($key.'.line', [], $locale))
            ->action(__('mail.onboarding_nudge.action', [], $locale), url($this->path))
            ->line(__('mail.onboarding_nudge.footer', [], $locale))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)], $locale));
    }
}
