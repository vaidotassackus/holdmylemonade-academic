<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProfileDeletedNotification extends Notification
{
    use Queueable;

    public function __construct(private mixed $user, private array $meta = []) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        // Support both User model and array data
        $userData = $this->meta['user_data'] ?? null;

        $id = $userData['id'] ?? ($this->user->id ?? 'n/a');
        $name = $userData['name'] ?? ($this->user->name ?? 'n/a');
        $email = $userData['email'] ?? ($this->user->email ?? 'n/a');
        $username = $userData['username'] ?? ($this->user->username ?? 'n/a');
        $role = $userData['role'] ?? ($this->user->role ?? 'n/a');
        $familyId = $userData['family_id'] ?? ($this->user->family_id ?? 'n/a');
        $timezone = $userData['timezone'] ?? ($this->user->timezone ?? 'n/a');
        $locale = $userData['last_locale'] ?? ($this->user->last_locale ?? 'n/a');

        $message = (new MailMessage)
            ->subject('Profile deleted')
            ->line('A user deleted their profile.')
            ->line('User ID: '.$id)
            ->line('Name: '.($name ?? 'n/a'))
            ->line('Email: '.($email ?? 'n/a'))
            ->line('Username: '.($username ?? 'n/a'))
            ->line('Role: '.($role ?? 'n/a'))
            ->line('Family ID: '.($familyId ?? 'n/a'))
            ->line('Timezone: '.($timezone ?? 'n/a'))
            ->line('Locale: '.($locale ?? 'n/a'))
            ->line('Deleted at: '.($this->meta['deleted_at'] ?? now()));

        if (! empty($this->meta['ip'])) {
            $message->line('IP: '.$this->meta['ip']);
        }
        if (! empty($this->meta['user_agent'])) {
            $message->line('User agent: '.$this->meta['user_agent']);
        }

        return $message;
    }
}
