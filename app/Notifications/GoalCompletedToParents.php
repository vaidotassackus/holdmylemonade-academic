<?php

namespace App\Notifications;

use App\Models\Goal;
use App\Models\User;
use App\Notifications\Concerns\HasUnsubscribeLink;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GoalCompletedToParents extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    public function __construct(
        public Goal $goal,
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

        $url = url('/family-goals');

        return (new MailMessage)
            ->subject(__('mail.goal_completed.subject'))
            ->greeting(__('mail.goal_completed.greeting'))
            ->line(__('mail.goal_completed.line1', [
                'child' => $this->child->name,
                'title' => $this->goal->title,
            ]))
            ->line(__('mail.goal_completed.line2'))
            ->action(__('mail.goal_completed.action'), $url)
            ->line(__('mail.goal_completed.footer'))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)]));
    }
}
