<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MagicLoginLinkNotification extends Notification
{
    use Queueable;

    public function __construct(public string $magicLink) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $parentName = $notifiable->name ?: $this->translate('auth.defaultParentName', 'Parent');

        return (new MailMessage)
            ->subject($this->translate('auth.magicLinkSubject', 'Your sign-in link for Hold My Lemonade'))
            ->greeting($this->translate('auth.magicLinkGreeting', 'Hi :name,', ['name' => $parentName]))
            ->line($this->translate('auth.magicLinkLine', 'Tap the button below to sign in. This link can be used once.'))
            ->action($this->translate('auth.magicLinkAction', 'Sign in securely'), $this->magicLink)
            ->line($this->translate('auth.magicLinkIgnore', 'If you did not request this link, you can ignore this email.'));
    }

    private function translate(string $key, string $fallback, array $replace = []): string
    {
        $line = __($key, $replace);
        if ($line !== $key) {
            return $line;
        }

        foreach ($replace as $name => $value) {
            $fallback = str_replace(':'.$name, (string) $value, $fallback);
        }

        return $fallback;
    }
}
