<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

class FamilyAdultInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ?string $invitedByName = null, public ?string $roleInFamily = null) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $token = Password::broker()->createToken($notifiable);
        $resetUrl = url(route('password.reset', ['token' => $token, 'email' => $notifiable->email], false));

        $who = $this->invitedByName ?: 'Šeimos administratorius';
        $role = $this->roleInFamily ? " ({$this->roleInFamily})" : '';

        return (new MailMessage)
            ->subject('Kvietimas prisijungti prie Hold My Lemonade')
            ->greeting('Labas!')
            ->line("$who pakvietė tave prisijungti prie šeimos$role.")
            ->line('Spustelk žemiau ir susikurk savo slaptažodį:')
            ->action('Susikurti slaptažodį', $resetUrl)
            ->line('Jei negali paspausti mygtuko, nukopijuok šią nuorodą į naršyklę:')
            ->line($resetUrl);
    }
}
