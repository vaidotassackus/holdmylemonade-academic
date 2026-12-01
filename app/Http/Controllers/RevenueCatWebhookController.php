<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\PremiumSubscription;
use App\Models\User;
use App\Services\PremiumSubscriptionAdminNotifier;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RevenueCatWebhookController extends Controller
{
    public function __construct(
        private PremiumSubscriptionAdminNotifier $premiumSubscriptionAdminNotifier,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $secret = config('services.revenuecat.webhook_secret');

        if ($secret && ! $this->isValidSignature($request, $payload, $secret)) {
            Log::warning('RevenueCat webhook signature verification failed.');

            return response()->json(['error' => 'Invalid signature.'], 400);
        }

        if (! $secret) {
            if (! app()->environment(['local', 'testing'])) {
                Log::error('RevenueCat webhook secret is not configured.');

                return response()->json(['error' => 'Webhook secret not configured.'], 500);
            }

            Log::warning('RevenueCat webhook secret is not configured; accepting unsigned webhook in local/testing.');
        }

        $data = json_decode($payload, true);
        if (! is_array($data) || empty($data['event'])) {
            return response()->json(['error' => 'Invalid payload.'], 400);
        }

        $event = $data['event'];
        Log::info('RevenueCat webhook received', [
            'event_type' => $event['type'] ?? null,
            'app_user_id' => $event['app_user_id'] ?? null,
            'original_app_user_id' => $event['original_app_user_id'] ?? null,
            'aliases' => $event['aliases'] ?? null,
            'email' => $event['subscriber_attributes']['email']['value'] ?? $event['subscriber_attributes']['$email']['value'] ?? $event['email'] ?? null,
        ]);

        $user = $this->resolveUserFromEvent($event);
        if (! $user || ! $user->family_id) {
            Log::warning('RevenueCat webhook user/family not found.', [
                'app_user_id' => $event['app_user_id'] ?? null,
            ]);

            return response()->json(['received' => true]);
        }

        $family = Family::find($user->family_id);
        if (! $family) {
            Log::warning('RevenueCat webhook family not found.', [
                'family_id' => $user->family_id,
                'app_user_id' => $user->id,
            ]);

            return response()->json(['received' => true]);
        }

        $subscriptionId = $event['original_transaction_id']
            ?? $event['transaction_id']
            ?? ('user:'.$user->id);

        $expiresAt = $this->msToCarbon($event['expiration_at_ms'] ?? null);
        $purchasedAt = $this->msToCarbon($event['purchased_at_ms'] ?? null);
        $periodType = $event['period_type'] ?? null;

        $status = $this->deriveStatus($event['type'] ?? null, $expiresAt, $periodType);
        $trialEndsAt = $status === 'trialing' ? $expiresAt : null;

        $canceledAt = null;
        if (in_array($event['type'] ?? '', ['CANCELLATION', 'EXPIRATION', 'REFUND', 'REVOKE'], true)) {
            $canceledAt = $this->msToCarbon($event['event_timestamp_ms'] ?? null) ?? now();
        }

        $premiumSubscription = PremiumSubscription::updateOrCreate(
            [
                'provider' => 'revenuecat',
                'provider_subscription_id' => $subscriptionId,
            ],
            [
                'family_id' => $family->id,
                'plan_name' => $event['product_id'] ?? 'revenuecat',
                'status' => $status,
                'started_at' => $purchasedAt,
                'ends_at' => $expiresAt,
                'trial_ends_at' => $trialEndsAt,
                'canceled_at' => $canceledAt,
                'metadata' => [
                    'app_user_id' => $user->id,
                    'event_type' => $event['type'] ?? null,
                    'product_id' => $event['product_id'] ?? null,
                    'entitlement_ids' => $event['entitlement_ids'] ?? null,
                    'store' => $event['store'] ?? null,
                    'period_type' => $periodType,
                    'transaction_id' => $event['transaction_id'] ?? null,
                    'original_transaction_id' => $event['original_transaction_id'] ?? null,
                    'environment' => $event['environment'] ?? null,
                ],
            ]
        );

        $wasPremium = $family->is_premium;
        app(\App\Services\VerifiedPaymentRecorder::class)->revenueCat((int) $family->id, $event);
        $newPremium = $family->hasActivePremium();
        $family->update([
            'is_premium' => $newPremium,
        ]);
        $family->users()->update([
            'is_premium' => $newPremium,
        ]);

        Log::info('RevenueCat premium sync applied', [
            'family_id' => $family->id,
            'user_id' => $user->id,
            'was_premium' => $wasPremium,
            'is_premium' => $newPremium,
        ]);

        $this->premiumSubscriptionAdminNotifier->notify($premiumSubscription);
        $this->syncAdminStatusNotification(
            subscription: $premiumSubscription,
            eventType: $event['type'] ?? null,
            isPremium: $newPremium,
            expiresAt: $expiresAt,
            canceledAt: $canceledAt,
        );

        return response()->json(['received' => true]);
    }

    private function syncAdminStatusNotification(
        PremiumSubscription $subscription,
        ?string $eventType,
        bool $isPremium,
        ?Carbon $expiresAt,
        ?Carbon $canceledAt,
    ): void {
        if ($eventType === 'CANCELLATION') {
            if ($isPremium) {
                $this->premiumSubscriptionAdminNotifier->notifyCancellationScheduled(
                    $subscription,
                    'RevenueCat cancellation requested',
                );
            } else {
                $this->premiumSubscriptionAdminNotifier->notifyAccessEnded(
                    $subscription,
                    'RevenueCat cancellation took effect',
                    ($expiresAt ?? $canceledAt)?->toIso8601String(),
                );
            }

            return;
        }

        if (in_array($eventType, ['EXPIRATION', 'REFUND', 'REVOKE'], true)) {
            $reason = match ($eventType) {
                'EXPIRATION' => 'RevenueCat subscription expired',
                'REFUND' => 'RevenueCat purchase refunded',
                'REVOKE' => 'RevenueCat access revoked',
            };

            $this->premiumSubscriptionAdminNotifier->notifyAccessEnded(
                $subscription,
                $reason,
                ($eventType === 'EXPIRATION' ? $expiresAt : $canceledAt)?->toIso8601String(),
            );

            return;
        }

        if (in_array($eventType, [
            'INITIAL_PURCHASE',
            'RENEWAL',
            'UNCANCELLATION',
            'NON_RENEWING_PURCHASE',
            'PRODUCT_CHANGE',
            'SUBSCRIPTION_EXTENDED',
        ], true)) {
            $this->premiumSubscriptionAdminNotifier->resetStatusNotifications($subscription);
        }
    }

    private function deriveStatus(?string $eventType, ?Carbon $expiresAt, ?string $periodType): string
    {
        $activeTypes = [
            'INITIAL_PURCHASE',
            'RENEWAL',
            'UNCANCELLATION',
            'NON_RENEWING_PURCHASE',
            'PRODUCT_CHANGE',
            'SUBSCRIPTION_EXTENDED',
        ];

        $inactiveTypes = [
            'EXPIRATION',
            'REFUND',
            'REVOKE',
        ];

        if (in_array($eventType, $inactiveTypes, true)) {
            return 'canceled';
        }

        if ($expiresAt && $expiresAt->isPast()) {
            return 'canceled';
        }

        if ($periodType === 'trial' || $periodType === 'intro') {
            return 'trialing';
        }

        return in_array($eventType, $activeTypes, true) ? 'active' : 'active';
    }

    private function msToCarbon(?int $timestamp): ?Carbon
    {
        if (! $timestamp) {
            return null;
        }

        return Carbon::createFromTimestampMs($timestamp);
    }

    private function isValidSignature(Request $request, string $payload, string $secret): bool
    {
        $signature = $request->header('X-RevenueCat-Signature')
            ?? $request->header('X-RevCat-Signature')
            ?? null;
        $authorization = $request->header('Authorization');

        if ($authorization && $authorization === $secret) {
            return true;
        }

        if (! $signature) {
            return false;
        }

        $computedHex = hash_hmac('sha256', $payload, $secret);
        $computedBase64 = base64_encode(hash_hmac('sha256', $payload, $secret, true));

        return hash_equals($computedHex, $signature) || hash_equals($computedBase64, $signature);
    }

    private function resolveUserFromEvent(array $event): ?User
    {
        $candidateIds = [];
        $appUserId = $event['app_user_id'] ?? null;
        $originalAppUserId = $event['original_app_user_id'] ?? null;

        if ($appUserId) {
            $candidateIds[] = $appUserId;
        }

        if ($originalAppUserId) {
            $candidateIds[] = $originalAppUserId;
        }

        $aliases = $event['aliases'] ?? [];
        if (is_array($aliases)) {
            $candidateIds = array_merge($candidateIds, $aliases);
        }

        foreach ($candidateIds as $candidate) {
            if (is_numeric($candidate)) {
                $user = User::find((int) $candidate);
                if ($user) {
                    return $user;
                }
            }
        }

        $email = null;
        if (isset($event['subscriber_attributes']['email']['value'])) {
            $email = $event['subscriber_attributes']['email']['value'];
        } elseif (isset($event['subscriber_attributes']['$email']['value'])) {
            $email = $event['subscriber_attributes']['$email']['value'];
        } elseif (isset($event['email'])) {
            $email = $event['email'];
        }

        if ($email) {
            return User::where('email', $email)->first();
        }

        return null;
    }
}
