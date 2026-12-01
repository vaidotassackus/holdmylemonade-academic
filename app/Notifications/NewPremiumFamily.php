<?php

namespace App\Notifications;

use App\Models\Family;
use App\Models\PremiumSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewPremiumFamily extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(
        public Family $family,
        public PremiumSubscription $subscription,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $parent = $this->family->primaryMember()->with('user')->first()?->user
            ?? $this->family->users()->where('role', 'parent')->oldest('id')->first();
        $timezone = (string) config('services.admin_notifications.timezone', 'Europe/Vilnius');
        $startedAt = $this->subscription->started_at
            ? $this->subscription->started_at->timezone($timezone)->format('Y-m-d H:i:s T')
            : 'n/a';
        $parentLabel = $parent
            ? $parent->name.' ('.($parent->email ?: 'no email').')'
            : 'n/a';

        return (new MailMessage)
            ->subject('New Premium family #'.$this->family->id)
            ->line('A family has activated Premium.')
            ->line('Family: '.$this->family->name.' (#'.$this->family->id.')')
            ->line('Primary parent: '.$parentLabel)
            ->line('Provider: '.$this->providerLabel())
            ->line('Plan: '.($this->subscription->plan_name ?: 'n/a'))
            ->line('Status: '.$this->subscription->status)
            ->line('Started at: '.$startedAt)
            ->line('Parents: '.$this->family->users()->where('role', 'parent')->count())
            ->line('Kids: '.$this->family->users()->where('role', 'kid')->count());
    }

    private function providerLabel(): string
    {
        return match ($this->subscription->provider) {
            'revenuecat' => 'RevenueCat',
            'stripe' => 'Stripe',
            default => ucfirst((string) $this->subscription->provider),
        };
    }
}
