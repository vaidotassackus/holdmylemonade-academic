<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\HasUnsubscribeLink;
use App\Support\InactivityReason;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReengagementGoalSuggestionNotification extends Notification
{
    use HasUnsubscribeLink;
    use Queueable;

    public function __construct(
        public int $inactiveDays,
        public string $goalTitle,
        public int $lemo,
        public string $path,
        public ?string $childName = null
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

        $isParent = $notifiable->role === 'parent';
        $childName = $this->childName ?: __('mail.reengagement_goal.child_generic', [], $locale);

        $mail = (new MailMessage)
            ->subject(__($isParent ? 'mail.reengagement_goal.subject_parent' : 'mail.reengagement_goal.subject_kid', [], $locale))
            ->greeting(__('mail.reengagement_goal.greeting', ['name' => $notifiable->name], $locale))
            ->line(__($isParent ? 'mail.reengagement_goal.line_parent' : 'mail.reengagement_goal.line_kid', [
                'days' => $this->inactiveDays,
                'child' => $childName,
            ], $locale))
            ->line(__('mail.reengagement_goal.goal_line', [
                'goal' => $this->goalTitle,
                'lemo' => $this->lemo,
            ], $locale))
            ->action(__($isParent ? 'mail.reengagement_goal.action_parent' : 'mail.reengagement_goal.action_kid', [
                'child' => $childName,
            ], $locale), url($this->path));

        // Parents get a one-click "what got in the way?" with four fixed answers.
        if ($isParent && $notifiable instanceof User && $notifiable->exists && $notifiable->family_id) {
            $links = array_map(
                fn (string $reason) => '['.__('mail.reengagement_goal.reasons.'.$reason, [], $locale).']('.InactivityReason::url($notifiable, $reason).')',
                InactivityReason::REASONS,
            );
            // One answer a line: four links in one paragraph break mid-word on a phone.
            $mail->line(__('mail.reengagement_goal.reason_question', [], $locale));
            foreach ($links as $link) {
                $mail->line($link);
            }
        }

        // The closing sentence keeps the answers apart from the unsubscribe link.
        return $mail->line(__('mail.reengagement_goal.footer', [], $locale))
            ->line(__('mail.unsubscribe.line', ['url' => $this->unsubscribeUrl($notifiable)], $locale));
    }
}
