<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\PremiumSubscription;
use App\Services\PremiumSubscriptionAdminNotifier;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StripeWebhookController extends Controller
{
    public function __construct(
        private PremiumSubscriptionAdminNotifier $premiumSubscriptionAdminNotifier,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');
        $secret = config('services.stripe.webhook_secret');

        if (! $secret) {
            Log::warning('Stripe webhook secret is not configured.');

            return response()->json(['error' => 'Webhook secret not configured.'], 500);
        }

        if (! $this->isValidSignature($payload, $signature, $secret)) {
            Log::warning('Stripe webhook signature verification failed.');

            return response()->json(['error' => 'Invalid signature.'], 400);
        }

        $event = json_decode($payload, true);
        if (! is_array($event) || empty($event['type'])) {
            return response()->json(['error' => 'Invalid payload.'], 400);
        }

        $object = $event['data']['object'] ?? [];

        switch ($event['type']) {
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                $this->handleCheckoutSession($object);
                app(\App\Services\VerifiedPaymentRecorder::class)->stripeCheckout($object);
                break;
            case 'invoice.paid':
                app(\App\Services\VerifiedPaymentRecorder::class)->stripeInvoice($object);
                break;
            case 'charge.refunded':
                app(\App\Services\VerifiedPaymentRecorder::class)->stripeRefund($object);
                break;
            case 'customer.subscription.created':
            case 'customer.subscription.updated':
                $this->handleSubscriptionUpdated($object);
                break;
            case 'customer.subscription.deleted':
                $this->handleSubscriptionDeleted($object);
                break;
            default:
                break;
        }

        return response()->json(['received' => true]);
    }

    private function handleCheckoutSession(array $session): void
    {
        if (
            ($session['mode'] ?? null) !== 'subscription'
            || ($session['status'] ?? null) !== 'complete'
            || ! in_array($session['payment_status'] ?? null, ['paid', 'no_payment_required'], true)
        ) {
            return;
        }

        $subscription = $session['subscription'] ?? null;
        $subscriptionId = is_array($subscription) ? ($subscription['id'] ?? null) : $subscription;
        if (! $subscriptionId) {
            return;
        }

        $familyId = filter_var(
            $session['client_reference_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if (! $familyId) {
            Log::warning('Stripe checkout session missing family reference.', [
                'session_id' => $session['id'] ?? null,
            ]);

            return;
        }

        $family = Family::find($familyId);
        if (! $family) {
            Log::warning('Stripe webhook family not found.', [
                'family_id' => $familyId,
                'subscription_id' => $subscriptionId,
            ]);

            return;
        }

        $metadata = [
            'stripe_customer_id' => $session['customer'] ?? null,
            'stripe_checkout_session_id' => $session['id'] ?? null,
        ];

        $premiumSubscription = PremiumSubscription::updateOrCreate(
            [
                'provider' => 'stripe',
                'provider_subscription_id' => $subscriptionId,
            ],
            [
                'family_id' => $family->id,
                'plan_name' => 'stripe',
                'status' => 'active',
                'started_at' => now(),
                'metadata' => $metadata,
            ]
        );

        $family->update(['is_premium' => true]);
        $family->users()->update(['is_premium' => true]);
        $this->premiumSubscriptionAdminNotifier->notify($premiumSubscription);
    }

    private function handleSubscriptionUpdated(array $subscription): void
    {
        $subscriptionId = $subscription['id'] ?? null;
        if (! $subscriptionId) {
            return;
        }

        $premium = PremiumSubscription::where('provider', 'stripe')
            ->where('provider_subscription_id', $subscriptionId)
            ->first();

        if (! $premium) {
            return;
        }

        $status = $subscription['status'] ?? 'active';
        $priceId = data_get($subscription, 'items.data.0.price.id');
        $cancelAtPeriodEnd = (bool) ($subscription['cancel_at_period_end'] ?? false);
        $cancelAt = $subscription['cancel_at'] ?? null;
        $currentPeriodEnd = $subscription['current_period_end'] ?? null;

        $premium->plan_name = $priceId ?: $premium->plan_name;
        $premium->status = $status;
        $premium->started_at = $this->timestampToCarbon($subscription['created'] ?? null);
        $premium->trial_ends_at = $this->timestampToCarbon($subscription['trial_end'] ?? null);
        $premium->canceled_at = $this->timestampToCarbon($subscription['canceled_at'] ?? null);

        if ($cancelAt) {
            $premium->ends_at = $this->timestampToCarbon($cancelAt);
        } elseif ($cancelAtPeriodEnd && $currentPeriodEnd) {
            $premium->ends_at = $this->timestampToCarbon($currentPeriodEnd);
        } else {
            $premium->ends_at = null;
        }

        $premium->save();

        if ($premium->family) {
            $premium->family->update([
                'is_premium' => $premium->family->hasActivePremium(),
            ]);
            $premium->family->users()->update([
                'is_premium' => $premium->family->hasActivePremium(),
            ]);
        }

        $this->syncAdminStatusNotification(
            subscription: $premium,
            status: $status,
            cancellationScheduled: $cancelAtPeriodEnd || (bool) $cancelAt,
        );
    }

    private function handleSubscriptionDeleted(array $subscription): void
    {
        $subscriptionId = $subscription['id'] ?? null;
        if (! $subscriptionId) {
            return;
        }

        $premium = PremiumSubscription::where('provider', 'stripe')
            ->where('provider_subscription_id', $subscriptionId)
            ->first();

        if (! $premium) {
            return;
        }

        $premium->status = 'canceled';
        $premium->canceled_at = $this->timestampToCarbon($subscription['canceled_at'] ?? null) ?? now();
        $premium->ends_at = $this->timestampToCarbon($subscription['ended_at'] ?? null)
            ?? $this->timestampToCarbon($subscription['current_period_end'] ?? null)
            ?? now();
        $premium->save();

        if ($premium->family) {
            $premium->family->update([
                'is_premium' => $premium->family->hasActivePremium(),
            ]);
            $premium->family->users()->update([
                'is_premium' => $premium->family->hasActivePremium(),
            ]);
        }

        $this->premiumSubscriptionAdminNotifier->notifyAccessEnded(
            $premium,
            'Stripe subscription deleted',
            ($premium->canceled_at ?? $premium->ends_at)?->toIso8601String(),
        );
    }

    private function syncAdminStatusNotification(
        PremiumSubscription $subscription,
        string $status,
        bool $cancellationScheduled,
    ): void {
        if (in_array($status, ['active', 'trialing'], true)) {
            if ($cancellationScheduled) {
                $this->premiumSubscriptionAdminNotifier->notifyCancellationScheduled(
                    $subscription,
                    'Stripe cancellation requested',
                );
            } else {
                $this->premiumSubscriptionAdminNotifier->resetStatusNotifications($subscription);
            }

            return;
        }

        if (! in_array($status, ['canceled', 'unpaid', 'incomplete_expired', 'paused'], true)) {
            return;
        }

        $reason = match ($status) {
            'canceled' => 'Stripe subscription canceled',
            'unpaid' => 'Stripe subscription became unpaid',
            'incomplete_expired' => 'Stripe subscription setup expired',
            'paused' => 'Stripe subscription paused',
        };

        $this->premiumSubscriptionAdminNotifier->notifyAccessEnded(
            $subscription,
            $reason,
            ($subscription->canceled_at ?? $subscription->ends_at)?->toIso8601String(),
        );
    }

    private function timestampToCarbon(?int $timestamp): ?Carbon
    {
        if (! $timestamp) {
            return null;
        }

        return Carbon::createFromTimestamp($timestamp);
    }

    private function isValidSignature(string $payload, ?string $signature, string $secret): bool
    {
        if (! $signature) {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signature) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, null);
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if (! $timestamp || empty($signatures)) {
            return false;
        }

        $tolerance = 300;
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return false;
        }

        $signedPayload = $timestamp.'.'.$payload;
        $computed = hash_hmac('sha256', $signedPayload, $secret);

        foreach ($signatures as $expected) {
            if (hash_equals($expected, $computed)) {
                return true;
            }
        }

        return false;
    }
}
