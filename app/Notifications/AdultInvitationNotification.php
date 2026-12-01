<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdultInvitationNotification extends Notification
{
    use Queueable;

    public string $token;

    public function __construct(string $token)
    {
        $this->token = $token;
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = url(
            route(
                'password.reset',
                [
                    'token' => $this->token,
                    'email' => $notifiable->getEmailForPasswordReset(),
                ],
                false
            )
        );

        return (new MailMessage)
            ->subject(__('mail.adult_invite.subject'))
            ->greeting(__('mail.adult_invite.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.adult_invite.line1'))
            ->line(__('mail.adult_invite.line2'))
            ->action(__('mail.adult_invite.action'), $url)
            ->line(__('mail.adult_invite.footer'));
    }
}
