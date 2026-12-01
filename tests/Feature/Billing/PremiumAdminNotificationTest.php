<?php

namespace Tests\Feature\Billing;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\PremiumSubscription;
use App\Models\User;
use App\Notifications\NewPremiumFamily;
use App\Notifications\PremiumSubscriptionStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PremiumAdminNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config([
            'services.admin_notifications.email' => 'admin@example.com',
            'services.revenuecat.webhook_secret' => 'revenuecat-secret',
            'services.stripe.webhook_secret' => 'whsec-test',
        ]);
    }

    public function test_revenuecat_initial_purchase_notifies_admin_once(): void
    {
        [$family, $parent] = $this->primaryParentFixture('Mobile Premium Family');
        $payload = $this->revenueCatPayload($parent, 'INITIAL_PURCHASE');

        $this->postRevenueCatWebhook($payload)->assertOk();
        $this->postRevenueCatWebhook($payload)->assertOk();

        $subscription = PremiumSubscription::query()
            ->where('provider_subscription_id', 'rc_original_123')
            ->firstOrFail();

        $this->assertTrue((bool) $family->fresh()->is_premium);
        $this->assertNotNull($subscription->admin_notification_sent_at);
        Notification::assertSentOnDemandTimes(NewPremiumFamily::class, 1);
        Notification::assertSentOnDemand(
            NewPremiumFamily::class,
            function (NewPremiumFamily $notification, array $channels, $notifiable) use ($family): bool {
                $mail = $notification->toMail($notifiable);

                return $notifiable->routeNotificationFor('mail') === 'admin@example.com'
                    && $channels === ['mail']
                    && $mail->subject === 'New Premium family #'.$family->id
                    && collect($mail->introLines)->contains('Provider: RevenueCat')
                    && collect($mail->introLines)->contains('Plan: com.holdmylemonade.premium.monthly:monthly');
            }
        );
    }

    public function test_stripe_paid_checkout_notifies_admin_once(): void
    {
        [$family] = $this->primaryParentFixture('Web Premium Family');
        $payload = $this->stripeCheckoutPayload($family);

        $this->postSignedStripeWebhook($payload)->assertOk();
        $this->postSignedStripeWebhook($payload)->assertOk();

        $subscription = PremiumSubscription::query()
            ->where('provider_subscription_id', 'sub_paid_123')
            ->firstOrFail();

        $this->assertTrue((bool) $family->fresh()->is_premium);
        $this->assertNotNull($subscription->admin_notification_sent_at);
        Notification::assertSentOnDemandTimes(NewPremiumFamily::class, 1);
    }

    public function test_revenuecat_cancellation_and_expiration_notify_admin_once_each(): void
    {
        [$family, $parent] = $this->primaryParentFixture('Canceled Mobile Family');
        $expirationAt = now()->addMonth();

        $this->postRevenueCatWebhook(
            $this->revenueCatPayload($parent, 'INITIAL_PURCHASE', $expirationAt->getTimestampMs())
        )->assertOk();

        $cancellation = $this->revenueCatPayload(
            $parent,
            'CANCELLATION',
            $expirationAt->getTimestampMs(),
        );
        $this->postRevenueCatWebhook($cancellation)->assertOk();
        $this->postRevenueCatWebhook($cancellation)->assertOk();

        $subscription = PremiumSubscription::query()
            ->where('provider_subscription_id', 'rc_original_123')
            ->firstOrFail();

        $this->assertTrue((bool) $family->fresh()->is_premium);
        $this->assertSame('active', $subscription->status);
        $this->assertNotNull($subscription->admin_cancellation_notification_sent_at);
        Notification::assertSentOnDemandTimes(PremiumSubscriptionStatusChanged::class, 1);
        Notification::assertSentOnDemand(
            PremiumSubscriptionStatusChanged::class,
            function (PremiumSubscriptionStatusChanged $notification, array $channels, $notifiable) use ($family): bool {
                $mail = $notification->toMail($notifiable);

                return $notification->change === PremiumSubscriptionStatusChanged::CANCELLATION_SCHEDULED
                    && $channels === ['mail']
                    && $mail->subject === 'Premium cancellation scheduled #'.$family->id
                    && collect($mail->introLines)->contains('Reason: RevenueCat cancellation requested');
            }
        );

        $expiredAt = now()->subMinute();
        $expiration = $this->revenueCatPayload(
            $parent,
            'EXPIRATION',
            $expiredAt->getTimestampMs(),
        );
        $this->postRevenueCatWebhook($expiration)->assertOk();
        $this->postRevenueCatWebhook($expiration)->assertOk();

        $subscription->refresh();
        $this->assertFalse((bool) $family->fresh()->is_premium);
        $this->assertSame('canceled', $subscription->status);
        $this->assertNotNull($subscription->admin_ended_notification_sent_at);
        Notification::assertSentOnDemandTimes(PremiumSubscriptionStatusChanged::class, 2);
        Notification::assertSentOnDemand(
            PremiumSubscriptionStatusChanged::class,
            function (PremiumSubscriptionStatusChanged $notification, array $channels, $notifiable) use ($family): bool {
                $mail = $notification->toMail($notifiable);

                return $notification->change === PremiumSubscriptionStatusChanged::ACCESS_ENDED
                    && $channels === ['mail']
                    && $mail->subject === 'Premium access ended #'.$family->id
                    && collect($mail->introLines)->contains('Reason: RevenueCat subscription expired');
            }
        );
    }

    public function test_revenuecat_uncancellation_allows_a_later_cancellation_email(): void
    {
        [, $parent] = $this->primaryParentFixture('Returning Mobile Family');
        $expirationAt = now()->addMonth()->getTimestampMs();

        $this->postRevenueCatWebhook(
            $this->revenueCatPayload($parent, 'INITIAL_PURCHASE', $expirationAt)
        )->assertOk();
        $this->postRevenueCatWebhook(
            $this->revenueCatPayload($parent, 'CANCELLATION', $expirationAt)
        )->assertOk();

        $subscription = PremiumSubscription::query()
            ->where('provider_subscription_id', 'rc_original_123')
            ->firstOrFail();
        $this->assertNotNull($subscription->admin_cancellation_notification_sent_at);

        $this->postRevenueCatWebhook(
            $this->revenueCatPayload($parent, 'UNCANCELLATION', $expirationAt)
        )->assertOk();
        $this->assertNull($subscription->fresh()->admin_cancellation_notification_sent_at);

        $this->postRevenueCatWebhook(
            $this->revenueCatPayload($parent, 'CANCELLATION', $expirationAt)
        )->assertOk();

        Notification::assertSentOnDemandTimes(PremiumSubscriptionStatusChanged::class, 2);
    }

    public function test_stripe_cancellation_and_deletion_notify_admin_once_each(): void
    {
        [$family] = $this->primaryParentFixture('Canceled Web Family');
        $this->postSignedStripeWebhook($this->stripeCheckoutPayload($family))->assertOk();

        $cancellation = $this->stripeSubscriptionPayload('customer.subscription.updated', [
            'cancel_at_period_end' => true,
            'current_period_end' => now()->addMonth()->timestamp,
        ]);
        $this->postSignedStripeWebhook($cancellation)->assertOk();
        $this->postSignedStripeWebhook($cancellation)->assertOk();

        $subscription = PremiumSubscription::query()
            ->where('provider_subscription_id', 'sub_paid_123')
            ->firstOrFail();

        $this->assertTrue((bool) $family->fresh()->is_premium);
        $this->assertNotNull($subscription->admin_cancellation_notification_sent_at);
        Notification::assertSentOnDemandTimes(PremiumSubscriptionStatusChanged::class, 1);

        $endedAt = now();
        $deletion = $this->stripeSubscriptionPayload('customer.subscription.deleted', [
            'status' => 'canceled',
            'canceled_at' => $endedAt->timestamp,
            'ended_at' => $endedAt->timestamp,
            'current_period_end' => $endedAt->timestamp,
        ]);
        $this->postSignedStripeWebhook($deletion)->assertOk();
        $this->postSignedStripeWebhook($deletion)->assertOk();

        $subscription->refresh();
        $this->assertFalse((bool) $family->fresh()->is_premium);
        $this->assertSame('canceled', $subscription->status);
        $this->assertNotNull($subscription->admin_ended_notification_sent_at);
        Notification::assertSentOnDemandTimes(PremiumSubscriptionStatusChanged::class, 2);
        Notification::assertSentOnDemand(
            PremiumSubscriptionStatusChanged::class,
            function (PremiumSubscriptionStatusChanged $notification, array $channels, $notifiable) use ($family): bool {
                $mail = $notification->toMail($notifiable);

                return $notification->change === PremiumSubscriptionStatusChanged::ACCESS_ENDED
                    && $channels === ['mail']
                    && $mail->subject === 'Premium access ended #'.$family->id
                    && collect($mail->introLines)->contains('Reason: Stripe subscription deleted');
            }
        );
    }

    private function primaryParentFixture(string $familyName): array
    {
        $family = Family::query()->create(['name' => $familyName]);
        $parent = User::factory()->create([
            'name' => 'Premium Parent',
            'email' => 'premium-parent@example.com',
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        FamilyMember::query()->create([
            'family_id' => $family->id,
            'user_id' => $parent->id,
            'role_in_family' => 'guardian',
            'is_primary' => true,
        ]);

        return [$family, $parent];
    }

    private function stripeCheckoutPayload(Family $family): string
    {
        return json_encode([
            'id' => 'evt_paid_123',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_paid_123',
                    'mode' => 'subscription',
                    'status' => 'complete',
                    'payment_status' => 'paid',
                    'client_reference_id' => (string) $family->id,
                    'subscription' => 'sub_paid_123',
                    'customer' => 'cus_paid_123',
                ],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function revenueCatPayload(
        User $parent,
        string $eventType,
        ?int $expirationAtMs = null,
    ): array {
        return [
            'event' => [
                'type' => $eventType,
                'app_user_id' => (string) $parent->id,
                'original_transaction_id' => 'rc_original_123',
                'transaction_id' => 'rc_transaction_123',
                'product_id' => 'com.holdmylemonade.premium.monthly:monthly',
                'purchased_at_ms' => now()->subMinute()->getTimestampMs(),
                'expiration_at_ms' => $expirationAtMs ?? now()->addMonth()->getTimestampMs(),
                'event_timestamp_ms' => now()->getTimestampMs(),
                'period_type' => 'NORMAL',
                'store' => 'APP_STORE',
                'environment' => 'PRODUCTION',
            ],
        ];
    }

    private function postRevenueCatWebhook(array $payload)
    {
        return $this->withHeader('Authorization', 'revenuecat-secret')
            ->postJson('/api/revenuecat/webhook', $payload);
    }

    private function stripeSubscriptionPayload(string $eventType, array $overrides = []): string
    {
        return json_encode([
            'id' => 'evt_'.str_replace('.', '_', $eventType),
            'type' => $eventType,
            'data' => [
                'object' => array_replace([
                    'id' => 'sub_paid_123',
                    'status' => 'active',
                    'created' => now()->subMonth()->timestamp,
                    'trial_end' => null,
                    'canceled_at' => null,
                    'cancel_at' => null,
                    'cancel_at_period_end' => false,
                    'current_period_end' => now()->addMonth()->timestamp,
                    'items' => [
                        'data' => [
                            ['price' => ['id' => 'price_monthly']],
                        ],
                    ],
                ], $overrides),
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function postSignedStripeWebhook(string $payload)
    {
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec-test');

        return $this->call(
            'POST',
            '/api/stripe/webhook',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $payload,
        );
    }
}
