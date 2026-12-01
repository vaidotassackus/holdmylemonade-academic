<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewFamilyRegistered extends Notification
{
    use Queueable;

    public function __construct(private User $parent, private array $meta = []) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $childName = $this->meta['child_name'] ?? null;
        $childEmail = $this->meta['child_email'] ?? null;
        $childUsername = $this->meta['child_username'] ?? null;

        $registrationMethod = $this->meta['registration_method'] ?? 'email';

        $message = (new MailMessage)
            ->subject('New family registered')
            ->line('A new family has registered.')
            ->line('Parent: '.$this->parent->name.' ('.$this->parent->email.')')
            ->line('Parent ID: '.$this->parent->id)
            ->line('Family ID: '.($this->parent->family_id ?? 'n/a'))
            ->line('Role in family: '.($this->meta['role_in_family'] ?? 'n/a'))
            ->line('Registration method: '.$registrationMethod)
            ->line('Created at: '.$this->parent->created_at);

        if ($this->meta['add_child_now'] ?? false) {
            $childParts = array_filter([
                $childName ? "name={$childName}" : null,
                $childEmail ? "email={$childEmail}" : null,
                $childUsername ? "username={$childUsername}" : null,
            ]);
            $message->line('Child added: '.($childParts ? implode(', ', $childParts) : 'yes'));
        } else {
            $message->line('Child added: no');
        }

        if (! empty($this->meta['ip'])) {
            $message->line('IP: '.$this->meta['ip']);
        }
        if (! empty($this->meta['user_agent'])) {
            $message->line('User agent: '.$this->meta['user_agent']);
        }

        return $message;
    }
}
