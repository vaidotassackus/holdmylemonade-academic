<?php

namespace App\Notifications;

use App\Notifications\Concerns\HasUnsubscribeLink;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PendingApprovalsNotification extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    public function __construct(
        public int $pendingCount,
        public ?string $sampleTitle = null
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

        // Same wording as the push, so a parent who gets one channel today and the
        // other tomorrow is not told two different stories.
        $body = $this->pendingCount === 1 && $this->sampleTitle !== null
            ? __('mail.pending_approvals_push.body_one', ['title' => $this->sampleTitle], $locale)
            : trans_choice('mail.pending_approvals_push.body_many', $this->pendingCount, ['count' => $this->pendingCount], $locale);

        return (new MailMessage)
            ->subject(__('mail.pending_approvals_mail.subject', [], $locale))
            ->greeting(__('mail.pending_approvals_mail.greeting', [], $locale))
            ->line($body)
            ->action(__('mail.pending_approvals_mail.action', [], $locale), url('/family-goals?tab=pending'))
            ->line(__('mail.pending_approvals_mail.footer', [], $locale))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)], $locale));
    }
}
