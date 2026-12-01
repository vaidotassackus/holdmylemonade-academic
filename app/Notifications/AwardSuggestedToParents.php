<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\HasUnsubscribeLink;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AwardSuggestedToParents extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    public function __construct(
        public string $awardTitle,
        public User $child,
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
        app()->setLocale($locale);

        $url = url(route('awards.parent', ['tab' => 'suggestions'], false));

        return (new MailMessage)
            ->subject(__('mail.award_suggested.subject'))
            ->greeting(__('mail.award_suggested.greeting'))
            ->line(__('mail.award_suggested.line1', [
                'child' => $this->child->name,
                'title' => $this->awardTitle,
            ]))
            ->line(__('mail.award_suggested.line2'))
            ->action(__('mail.award_suggested.action'), $url)
            ->line(__('mail.award_suggested.footer'))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)]));
    }
}
