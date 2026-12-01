<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

class ChildAccountInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ?string $parentName = null) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        // Sukuriam reset token naujam vartotojui (veikia ir „set password“ scenarijui)
        $token = Password::broker()->createToken($notifiable);
        $resetUrl = url(route('password.reset', ['token' => $token, 'email' => $notifiable->email], false));

        return (new MailMessage)
            ->subject('Kvietimas prisijungti prie Hold My Lemonade')
            ->greeting('Labas!')
            ->line(($this->parentName ?: 'Tėvas/Tėvelis').' pakvietė tave į Hold My Lemonade.')
            ->line('Spustelk žemiau ir susikurk savo slaptažodį:')
            ->action('Susikurti slaptažodį', $resetUrl)
            ->line('Jei negali paspausti mygtuko, nukopijuok šią nuorodą į naršyklę:')
            ->line($resetUrl);
    }
}
