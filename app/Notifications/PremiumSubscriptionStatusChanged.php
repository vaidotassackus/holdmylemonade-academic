<?php

namespace App\Notifications;

use App\Models\Family;
use App\Models\PremiumSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PremiumSubscriptionStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public const CANCELLATION_SCHEDULED = 'cancellation_scheduled';

    public const ACCESS_ENDED = 'access_ended';

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(
        public Family $family,
        public PremiumSubscription $subscription,
        public string $change,
        public string $reason,
        public ?string $effectiveAt = null,
    ) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $parent = $this->family->primaryMember()->with('user')->first()?->user
            ?? $this->family->users()->where('role', 'parent')->oldest('id')->first();
        $parentLabel = $parent
            ? $parent->name.' ('.($parent->email ?: 'no email').')'
            : 'n/a';

        $message = (new MailMessage)
            ->subject($this->subject())
            ->line($this->summary())
            ->line('Family: '.$this->family->name.' (#'.$this->family->id.')')
            ->line('Primary parent: '.$parentLabel)
            ->line('Provider: '.$this->providerLabel())
            ->line('Plan: '.($this->subscription->plan_name ?: 'n/a'))
            ->line('Reason: '.$this->reason);

        if ($this->change === self::CANCELLATION_SCHEDULED) {
            $message->line('Premium remains active until: '.$this->formattedEffectiveAt());
        } else {
            $message->line('Premium ended at: '.$this->formattedEffectiveAt());
        }

        return $message;
    }

    private function subject(): string
    {
        $prefix = $this->change === self::CANCELLATION_SCHEDULED
            ? 'Premium cancellation scheduled'
            : 'Premium access ended';

        return $prefix.' #'.$this->family->id;
    }

    private function summary(): string
    {
        return $this->change === self::CANCELLATION_SCHEDULED
            ? 'A family has disabled automatic Premium renewal.'
            : "A family's Premium access has ended.";
    }

    private function providerLabel(): string
    {
        return match ($this->subscription->provider) {
            'revenuecat' => 'RevenueCat',
            'stripe' => 'Stripe',
            default => ucfirst((string) $this->subscription->provider),
        };
    }

    private function formattedEffectiveAt(): string
    {
        if (! $this->effectiveAt) {
            return 'n/a';
        }

        return CarbonImmutable::parse($this->effectiveAt)
            ->timezone((string) config('services.admin_notifications.timezone', 'Europe/Vilnius'))
            ->format('Y-m-d H:i:s T');
    }
}
