<?php

namespace App\Services;

use App\Models\PremiumSubscription;
use App\Notifications\NewPremiumFamily;
use App\Notifications\PremiumSubscriptionStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class PremiumSubscriptionAdminNotifier
{
    private const PAID_PROVIDERS = ['stripe', 'revenuecat'];

    public function notify(PremiumSubscription $subscription): bool
    {
        return $this->dispatchOnce(
            subscription: $subscription,
            sentAtColumn: 'admin_notification_sent_at',
            notificationFactory: fn ($family, $lockedSubscription) => new NewPremiumFamily(
                $family,
                $lockedSubscription,
            ),
            eligibility: fn ($lockedSubscription) => $this->isActive($lockedSubscription),
        );
    }

    public function notifyCancellationScheduled(
        PremiumSubscription $subscription,
        string $reason,
    ): bool {
        return $this->dispatchOnce(
            subscription: $subscription,
            sentAtColumn: 'admin_cancellation_notification_sent_at',
            notificationFactory: fn ($family, $lockedSubscription) => new PremiumSubscriptionStatusChanged(
                family: $family,
                subscription: $lockedSubscription,
                change: PremiumSubscriptionStatusChanged::CANCELLATION_SCHEDULED,
                reason: $reason,
                effectiveAt: $lockedSubscription->ends_at?->toIso8601String(),
            ),
            eligibility: fn ($lockedSubscription) => $this->isActive($lockedSubscription),
        );
    }

    public function notifyAccessEnded(
        PremiumSubscription $subscription,
        string $reason,
        ?string $effectiveAt = null,
    ): bool {
        return $this->dispatchOnce(
            subscription: $subscription,
            sentAtColumn: 'admin_ended_notification_sent_at',
            notificationFactory: fn ($family, $lockedSubscription) => new PremiumSubscriptionStatusChanged(
                family: $family,
                subscription: $lockedSubscription,
                change: PremiumSubscriptionStatusChanged::ACCESS_ENDED,
                reason: $reason,
                effectiveAt: $effectiveAt
                    ?? $lockedSubscription->canceled_at?->toIso8601String()
                    ?? $lockedSubscription->ends_at?->toIso8601String(),
            ),
            eligibility: fn ($lockedSubscription) => ! $this->isActive($lockedSubscription),
        );
    }

    public function resetStatusNotifications(PremiumSubscription $subscription): void
    {
        if (! in_array($subscription->provider, self::PAID_PROVIDERS, true)) {
            return;
        }

        PremiumSubscription::query()
            ->whereKey($subscription->id)
            ->update([
                'admin_cancellation_notification_sent_at' => null,
                'admin_ended_notification_sent_at' => null,
            ]);
    }

    private function dispatchOnce(
        PremiumSubscription $subscription,
        string $sentAtColumn,
        callable $notificationFactory,
        callable $eligibility,
    ): bool {
        if (! in_array($subscription->provider, self::PAID_PROVIDERS, true)) {
            return false;
        }

        $adminEmail = (string) config('services.admin_notifications.email');
        if ($adminEmail === '') {
            Log::warning('Premium admin notification skipped because ADMIN_EMAIL is not configured.', [
                'premium_subscription_id' => $subscription->id,
                'family_id' => $subscription->family_id,
            ]);

            return false;
        }

        return DB::transaction(function () use (
            $subscription,
            $sentAtColumn,
            $notificationFactory,
            $eligibility,
            $adminEmail,
        ): bool {
            $lockedSubscription = PremiumSubscription::query()
                ->with('family')
                ->lockForUpdate()
                ->find($subscription->id);

            if (! $lockedSubscription
                || $lockedSubscription->{$sentAtColumn}
                || ! $eligibility($lockedSubscription)
                || ! $lockedSubscription->family) {
                return false;
            }

            Notification::route('mail', $adminEmail)
                ->notify($notificationFactory($lockedSubscription->family, $lockedSubscription));

            $lockedSubscription->forceFill([
                $sentAtColumn => now(),
            ])->save();

            return true;
        });
    }

    private function isActive(PremiumSubscription $subscription): bool
    {
        return PremiumSubscription::query()
            ->whereKey($subscription->id)
            ->active()
            ->exists();
    }
}
