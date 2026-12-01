<?php

namespace Tests\Feature\Billing;

use App\Models\Family;
use App\Models\PremiumSubscription;
use App\Models\User;
use App\Services\VerifiedPaymentRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VerifiedPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-09-06 12:00:00', 'UTC'));
        Notification::fake();
        config([
            'services.stripe.webhook_secret' => 'whsec_verified_payments',
            'services.revenuecat.webhook_secret' => 'revenuecat_verified_payments',
        ]);
    }

    public function test_stripe_only_records_completed_live_positive_subscription_payments(): void
    {
        [$family] = $this->familyFixture();
        $recorder = app(VerifiedPaymentRecorder::class);
        foreach ([
            ['livemode' => false],
            ['livemode' => null],
            ['payment_status' => 'unpaid'],
            ['payment_status' => 'no_payment_required'],
            ['status' => 'open'],
            ['mode' => 'payment'],
            ['amount_total' => 0],
            ['amount_total' => -400],
            ['amount_total' => 'invalid'],
            ['currency' => ''],
            ['invoice' => null],
            ['subscription' => null],
            ['client_reference_id' => 999999],
        ] as $invalid) {
            $recorder->stripeCheckout(array_replace($this->stripeCheckout($family), $invalid));
        }
        $this->assertDatabaseCount('verified_payments', 0);

        $recorder->stripeCheckout($this->stripeCheckout($family));
        $this->assertDatabaseHas('verified_payments', [
            'family_id' => $family->id,
            'provider' => 'stripe',
            'transaction_id' => 'in_verified',
            'subscription_id' => 'sub_verified',
            'amount' => 4,
            'currency' => 'EUR',
            'refunded_at' => null,
        ]);
    }

    public function test_stripe_uses_currency_specific_minor_units(): void
    {
        [$family] = $this->familyFixture();
        foreach ([
            'EUR' => [400, 4],
            'JPY' => [400, 400],
            'KWD' => [4000, 4],
            'ISK' => [40000, 400],
            'UGX' => [40000, 400],
            'HUF' => [40000, 400],
        ] as $currency => [$minorUnits, $majorUnits]) {
            app(VerifiedPaymentRecorder::class)->stripeCheckout(array_replace($this->stripeCheckout($family), [
                'invoice' => ['id' => 'in_'.$currency],
                'subscription' => ['id' => 'sub_verified'],
                'currency' => strtolower($currency),
                'amount_total' => $minorUnits,
            ]));
            $this->assertDatabaseHas('verified_payments', [
                'transaction_id' => 'in_'.$currency,
                'currency' => $currency,
                'amount' => $majorUnits,
            ]);
        }
    }

    public function test_checkout_and_invoice_are_deduplicated_in_either_delivery_order(): void
    {
        [$family] = $this->familyFixture();
        $recorder = app(VerifiedPaymentRecorder::class);

        $recorder->stripeCheckout($this->stripeCheckout($family));
        $recorder->stripeInvoice($this->stripeInvoice($family));
        $recorder->stripeCheckout($this->stripeCheckout($family));

        $invoice = array_replace($this->stripeInvoice($family), ['id' => 'in_invoice_first']);
        $session = array_replace($this->stripeCheckout($family), ['invoice' => 'in_invoice_first']);
        $recorder->stripeInvoice($invoice);
        $recorder->stripeCheckout($session);
        $this->assertDatabaseCount('verified_payments', 2);
        $this->assertEquals(8, DB::table('verified_payments')->sum('amount'));
    }

    public function test_stripe_invoice_resolves_existing_subscription_or_signed_metadata(): void
    {
        [$family] = $this->familyFixture();
        PremiumSubscription::create([
            'family_id' => $family->id,
            'provider' => 'stripe',
            'provider_subscription_id' => 'sub_existing',
            'status' => 'active',
        ]);
        $invoice = $this->stripeInvoice($family);
        unset($invoice['parent']);
        $invoice['subscription'] = 'sub_existing';
        app(VerifiedPaymentRecorder::class)->stripeInvoice($invoice);
        $this->assertDatabaseHas('verified_payments', [
            'transaction_id' => 'in_verified',
            'family_id' => $family->id,
            'subscription_id' => 'sub_existing',
        ]);

        $legacyMetadata = array_replace($this->stripeInvoice($family), [
            'id' => 'in_legacy_metadata',
            'subscription' => 'sub_legacy_metadata',
            'subscription_details' => ['metadata' => ['family_id' => (string) $family->id]],
        ]);
        unset($legacyMetadata['parent']);
        app(VerifiedPaymentRecorder::class)->stripeInvoice($legacyMetadata);
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'in_legacy_metadata', 'family_id' => $family->id]);
    }

    public function test_unpaid_test_out_of_band_or_free_invoices_do_not_create_payment_evidence(): void
    {
        [$family] = $this->familyFixture();
        foreach ([
            ['livemode' => false],
            ['paid' => false],
            ['status' => 'open'],
            ['paid_out_of_band' => true],
            ['amount_paid' => 0],
            ['amount_paid' => null],
            ['currency' => null],
            ['parent' => null],
        ] as $invalid) {
            app(VerifiedPaymentRecorder::class)->stripeInvoice(array_replace($this->stripeInvoice($family), $invalid));
        }
        $this->assertDatabaseCount('verified_payments', 0);
    }

    public function test_revenuecat_requires_a_production_paid_non_trial_purchase(): void
    {
        [$family] = $this->familyFixture();
        foreach ([
            ['environment' => 'SANDBOX'],
            ['environment' => null],
            ['period_type' => 'TRIAL'],
            ['period_type' => 'trial'],
            ['type' => 'SUBSCRIPTION_EXTENDED'],
            ['type' => 'UNCANCELLATION'],
            ['type' => 'PRODUCT_CHANGE'],
            ['is_family_share' => true],
            ['price_in_purchased_currency' => 0],
            ['price_in_purchased_currency' => -4],
            ['price_in_purchased_currency' => null],
            ['price_in_purchased_currency' => INF],
            ['currency' => null],
            ['transaction_id' => null],
        ] as $invalid) {
            app(VerifiedPaymentRecorder::class)->revenueCat($family->id, array_replace($this->revenueCatEvent(), $invalid));
        }
        $this->assertDatabaseCount('verified_payments', 0);

        $event = $this->revenueCatEvent();
        app(VerifiedPaymentRecorder::class)->revenueCat($family->id, $event);
        app(VerifiedPaymentRecorder::class)->revenueCat($family->id, $event);
        $this->assertDatabaseCount('verified_payments', 1);
        $this->assertDatabaseHas('verified_payments', [
            'provider' => 'revenuecat',
            'transaction_id' => 'rc_transaction',
            'amount' => 4,
            'currency' => 'EUR',
        ]);
    }

    public function test_revenuecat_usd_fallback_never_assumes_the_purchase_currency(): void
    {
        [$family] = $this->familyFixture();
        $event = $this->revenueCatEvent();
        unset($event['price_in_purchased_currency']);
        $event['price'] = 4.75;
        $event['currency'] = 'EUR';
        app(VerifiedPaymentRecorder::class)->revenueCat($family->id, $event);
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'rc_transaction', 'amount' => 4.75, 'currency' => 'USD']);

        $event['transaction_id'] = 'rc_local_price';
        $event['price_in_purchased_currency'] = 3.99;
        app(VerifiedPaymentRecorder::class)->revenueCat($family->id, $event);
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'rc_local_price', 'amount' => 3.99, 'currency' => 'EUR']);

        $event['transaction_id'] = 'rc_unknown_currency';
        unset($event['currency']);
        app(VerifiedPaymentRecorder::class)->revenueCat($family->id, $event);
        $this->assertDatabaseMissing('verified_payments', ['transaction_id' => 'rc_unknown_currency']);
    }

    public function test_paid_revenuecat_intro_offers_and_each_renewal_are_not_treated_as_free_trials(): void
    {
        [$family] = $this->familyFixture();
        foreach (['INITIAL_PURCHASE', 'RENEWAL', 'NON_RENEWING_PURCHASE'] as $type) {
            app(VerifiedPaymentRecorder::class)->revenueCat($family->id, array_replace($this->revenueCatEvent(), [
                'type' => $type,
                'transaction_id' => 'rc_'.$type,
                'period_type' => 'INTRO',
                'price_in_purchased_currency' => 1.99,
            ]));
        }
        $this->assertDatabaseCount('verified_payments', 3);
    }

    public function test_refunds_exclude_payments_even_when_delivered_before_the_purchase(): void
    {
        [$family] = $this->familyFixture();
        $recorder = app(VerifiedPaymentRecorder::class);
        $refundedAt = CarbonImmutable::now()->subMinute();
        $recorder->stripeCheckout($this->stripeCheckout($family));
        $recorder->refund('stripe', 'in_verified', $refundedAt);
        $recorder->stripeInvoice($this->stripeInvoice($family));
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'in_verified', 'refunded_at' => $refundedAt->toDateTimeString()]);

        $recorder->refund('stripe', 'in_out_of_order', $refundedAt);
        $recorder->stripeCheckout(array_replace($this->stripeCheckout($family), ['invoice' => 'in_out_of_order']));
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'in_out_of_order', 'refunded_at' => $refundedAt->toDateTimeString()]);
        $this->assertDatabaseCount('verified_payments', 2);
        $this->assertSame(0, DB::table('verified_payments')->whereNull('refunded_at')->count());
    }

    public function test_revenuecat_support_refund_is_not_confused_with_normal_cancellation(): void
    {
        [$family] = $this->familyFixture();
        $recorder = app(VerifiedPaymentRecorder::class);
        $recorder->revenueCat($family->id, $this->revenueCatEvent());
        $recorder->revenueCat($family->id, array_replace($this->revenueCatEvent(), [
            'type' => 'CANCELLATION', 'cancel_reason' => 'UNSUBSCRIBE',
        ]));
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'rc_transaction', 'refunded_at' => null]);

        $refund = array_replace($this->revenueCatEvent(), [
            'type' => 'CANCELLATION', 'cancel_reason' => 'CUSTOMER_SUPPORT',
            'event_timestamp_ms' => now()->getTimestampMs(),
        ]);
        $recorder->revenueCat($family->id, $refund);
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'rc_transaction', 'refunded_at' => now()->toDateTimeString()]);

        $refund['transaction_id'] = 'rc_refund_first';
        $recorder->revenueCat($family->id, $refund);
        $recorder->revenueCat($family->id, array_replace($this->revenueCatEvent(), ['transaction_id' => 'rc_refund_first']));
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'rc_refund_first', 'refunded_at' => now()->toDateTimeString()]);
    }

    public function test_signed_stripe_webhook_records_invoice_and_refund_evidence(): void
    {
        [$family] = $this->familyFixture();
        $this->postStripeWebhook('invoice.paid', $this->stripeInvoice($family), false)->assertStatus(400);
        $this->assertDatabaseCount('verified_payments', 0);
        $this->postStripeWebhook('invoice.paid', $this->stripeInvoice($family))->assertOk();
        $this->postStripeWebhook('checkout.session.completed', $this->stripeCheckout($family))->assertOk();
        $this->assertDatabaseCount('verified_payments', 1);

        $this->postStripeWebhook('charge.refunded', ['livemode' => true, 'invoice' => ['id' => 'in_verified']])->assertOk();
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'in_verified', 'refunded_at' => now()->toDateTimeString()]);
    }

    public function test_authenticated_revenuecat_webhook_records_payment_evidence(): void
    {
        [$family, $parent] = $this->familyFixture();
        $event = array_replace($this->revenueCatEvent(), [
            'app_user_id' => (string) $parent->id,
            'expiration_at_ms' => now()->addMonth()->getTimestampMs(),
        ]);
        $this->postJson('/api/revenuecat/webhook', ['event' => $event])->assertStatus(400);
        $this->assertDatabaseCount('verified_payments', 0);
        $this->withHeader('Authorization', 'revenuecat_verified_payments')
            ->postJson('/api/revenuecat/webhook', ['event' => $event])->assertOk();
        $this->assertDatabaseHas('verified_payments', ['family_id' => $family->id, 'transaction_id' => 'rc_transaction']);
    }

    public function test_confirmation_requires_parent_authentication_and_never_returns_other_families_payments(): void
    {
        [$family, $parent] = $this->familyFixture();
        [$otherFamily] = $this->familyFixture();
        app(VerifiedPaymentRecorder::class)->stripeCheckout($this->stripeCheckout($otherFamily));
        $url = $this->confirmationUrl();
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($parent)->getJson($url)->assertOk()->assertExactJson(['purchase' => null]);

        $kid = User::factory()->create(['family_id' => $family->id, 'role' => 'kid']);
        $this->actingAs($kid)->getJson($url)->assertForbidden();
        $unattached = User::factory()->create(['family_id' => null, 'role' => 'parent']);
        $this->actingAs($unattached)->getJson($url)->assertForbidden();
    }

    public function test_confirmation_returns_only_server_amount_currency_and_an_opaque_transaction_identifier(): void
    {
        [$family, $parent] = $this->familyFixture();
        app(VerifiedPaymentRecorder::class)->stripeCheckout($this->stripeCheckout($family));
        $this->actingAs($parent)->getJson($this->confirmationUrl().'&value=999&currency=USD')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['purchase' => [
                'transaction_id' => hash('sha256', 'stripe|in_verified'),
                'provider' => 'stripe',
                'value' => 4,
                'currency' => 'EUR',
            ]]);
        $this->actingAs($parent)->getJson($this->confirmationUrl('revenuecat'))->assertExactJson(['purchase' => null]);
    }

    public function test_confirmation_excludes_old_or_refunded_payments_and_validates_the_checkout_window(): void
    {
        [$family, $parent] = $this->familyFixture();
        app(VerifiedPaymentRecorder::class)->stripeCheckout(array_replace($this->stripeCheckout($family), ['created' => now()->subHours(2)->timestamp]));
        $this->actingAs($parent)->getJson($this->confirmationUrl())->assertExactJson(['purchase' => null]);

        app(VerifiedPaymentRecorder::class)->stripeCheckout(array_replace($this->stripeCheckout($family), ['invoice' => 'in_refunded']));
        app(VerifiedPaymentRecorder::class)->refund('stripe', 'in_refunded', CarbonImmutable::now());
        $this->actingAs($parent)->getJson($this->confirmationUrl())->assertExactJson(['purchase' => null]);

        foreach ([
            ['provider' => 'manual', 'since' => now()->subMinute()->getTimestampMs()],
            ['provider' => 'stripe', 'since' => now()->subDays(2)->getTimestampMs()],
            ['provider' => 'stripe', 'since' => now()->addMinutes(2)->getTimestampMs()],
            ['provider' => 'stripe', 'since' => 0],
            ['provider' => 'stripe', 'since' => 'invalid'],
            ['provider' => 'stripe', 'since' => PHP_INT_MAX],
        ] as $query) {
            $this->actingAs($parent)->getJson('/billing/confirmed-purchase?'.http_build_query($query))->assertUnprocessable();
        }
    }

    public function test_deleting_a_family_removes_its_identifiable_payment_records(): void
    {
        [$family] = $this->familyFixture();
        app(VerifiedPaymentRecorder::class)->stripeCheckout($this->stripeCheckout($family));
        $family->delete();
        $this->assertDatabaseCount('verified_payments', 0);
    }

    public function test_confirmation_does_not_return_future_dated_store_renewals(): void
    {
        [$family, $parent] = $this->familyFixture();
        app(VerifiedPaymentRecorder::class)->revenueCat($family->id, array_replace($this->revenueCatEvent(), [
            'type' => 'RENEWAL',
            'purchased_at_ms' => now()->addHours(12)->getTimestampMs(),
        ]));
        $this->actingAs($parent)->getJson($this->confirmationUrl('revenuecat'))
            ->assertOk()->assertExactJson(['purchase' => null]);
    }

    public function test_meta_purchase_uses_verified_family_payment_and_overrides_client_supplied_revenue(): void
    {
        $this->fakeMeta();
        [$family, $parent] = $this->familyFixture();
        app(VerifiedPaymentRecorder::class)->stripeCheckout($this->stripeCheckout($family));
        $transactionId = hash('sha256', 'stripe|in_verified');

        $this->actingAs($parent)->withUnencryptedCookie('hml_meta_consent', 'accepted')
            ->postJson('/analytics/events', [
                'name' => 'purchase',
                'meta_event_id' => 'untrusted-client-id',
                'params' => [
                    'transaction_id' => $transactionId,
                    'provider' => 'revenuecat', 'value' => 999, 'currency' => 'USD',
                    'family_id' => 999999, 'user_id' => 999999,
                ],
            ])->assertNoContent();

        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($transactionId) {
            $event = data_get($request->data(), 'data.0');

            return $event['event_name'] === 'Purchase'
                && $event['event_id'] === 'hml_purchase_'.$transactionId
                && (float) $event['custom_data']['value'] === 4.0
                && $event['custom_data']['currency'] === 'EUR'
                && $event['custom_data']['provider'] === 'stripe'
                && $event['custom_data']['transaction_id'] === $transactionId
                && ! array_key_exists('family_id', $event['custom_data'])
                && ! array_key_exists('user_id', $event['custom_data']);
        });
    }

    public function test_meta_rejects_unverified_other_family_refunded_and_legacy_purchase_events(): void
    {
        $this->fakeMeta();
        [$family, $parent] = $this->familyFixture();
        [$otherFamily] = $this->familyFixture();
        app(VerifiedPaymentRecorder::class)->stripeCheckout($this->stripeCheckout($otherFamily));
        app(VerifiedPaymentRecorder::class)->stripeCheckout(array_replace($this->stripeCheckout($family), ['invoice' => 'in_refunded']));
        app(VerifiedPaymentRecorder::class)->refund('stripe', 'in_refunded', CarbonImmutable::now());
        app(VerifiedPaymentRecorder::class)->stripeCheckout(array_replace($this->stripeCheckout($family), ['invoice' => 'in_own']));

        foreach ([
            ['purchase', 'not-a-verified-payment'],
            ['purchase', hash('sha256', 'stripe|in_verified')],
            ['purchase', hash('sha256', 'stripe|in_refunded')],
            ['purchase_complete', hash('sha256', 'stripe|in_own')],
            ['premium_activated', hash('sha256', 'stripe|in_own')],
        ] as [$eventName, $transactionId]) {
            $this->actingAs($parent)->withUnencryptedCookie('hml_meta_consent', 'accepted')
                ->postJson('/analytics/events', [
                    'name' => $eventName,
                    'params' => ['transaction_id' => $transactionId, 'value' => 999, 'currency' => 'USD'],
                ])->assertNoContent();
        }
        Http::assertNothingSent();
    }

    public function test_verified_meta_purchases_still_require_consent_and_exclude_native_or_child_requests(): void
    {
        $this->fakeMeta();
        [$family, $parent] = $this->familyFixture();
        $kid = User::factory()->create(['family_id' => $family->id, 'role' => 'kid', 'onboarding_completed_at' => now()]);
        app(VerifiedPaymentRecorder::class)->stripeCheckout($this->stripeCheckout($family));
        $event = ['name' => 'purchase', 'params' => ['transaction_id' => hash('sha256', 'stripe|in_verified')]];

        $this->actingAs($parent)->postJson('/analytics/events', $event)->assertNoContent();
        $this->actingAs($parent)->withUnencryptedCookie('hml_meta_consent', 'accepted')
            ->withHeader('User-Agent', 'HoldMyLemonadeApp/android')
            ->postJson('/analytics/events', $event)->assertNoContent();
        $this->actingAs($kid)->withHeader('User-Agent', 'Mozilla/5.0')->withUnencryptedCookie('hml_meta_consent', 'accepted')
            ->postJson('/analytics/events', $event)->assertNoContent();
        Http::assertNothingSent();
    }

    public function test_clover_invoice_verifies_payment_allocations_not_off_stripe_amounts(): void
    {
        [$family] = $this->familyFixture();
        config(['services.stripe.secret' => 'sk_test_verification']);
        $invoice = $this->stripeInvoice($family);
        unset($invoice['paid'], $invoice['paid_out_of_band']);
        Http::fake(['api.stripe.com/v1/invoice_payments*' => Http::response([
            'data' => [
                ['status' => 'paid', 'currency' => 'eur', 'amount_paid' => 300, 'payment' => ['type' => 'payment_intent']],
                ['status' => 'paid', 'currency' => 'eur', 'amount_paid' => 100, 'payment' => ['type' => 'payment_record']],
            ], 'has_more' => false,
        ])]);
        $this->postStripeWebhook('invoice.paid', $invoice)->assertOk();
        $this->assertDatabaseHas('verified_payments', ['transaction_id' => 'in_verified', 'amount' => 3, 'currency' => 'EUR']);
        Http::assertSent(fn ($request) => $request['invoice'] === 'in_verified' && $request->hasHeader('Stripe-Version', '2025-12-15.clover'));
    }

    public function test_clover_off_stripe_only_invoice_is_not_a_verified_payment(): void
    {
        [$family] = $this->familyFixture();
        config(['services.stripe.secret' => 'sk_test_verification']);
        $invoice = $this->stripeInvoice($family);
        unset($invoice['paid'], $invoice['paid_out_of_band']);
        Http::fake(['api.stripe.com/v1/invoice_payments*' => Http::response([
            'data' => [['status' => 'paid', 'currency' => 'eur', 'amount_paid' => 400, 'payment' => ['type' => 'payment_record']]],
            'has_more' => false,
        ])]);
        $this->postStripeWebhook('invoice.paid', $invoice)->assertOk();
        $this->assertDatabaseCount('verified_payments', 0);
    }

    public function test_clover_refund_resolves_payment_intent_to_invoice(): void
    {
        [$family] = $this->familyFixture();
        config(['services.stripe.secret' => 'sk_test_verification']);
        app(VerifiedPaymentRecorder::class)->stripeCheckout($this->stripeCheckout($family));
        Http::fake(['api.stripe.com/v1/invoice_payments*' => Http::response([
            'data' => [['invoice' => 'in_verified']], 'has_more' => false,
        ])]);
        $this->postStripeWebhook('charge.refunded', ['livemode' => true, 'payment_intent' => 'pi_refunded'])->assertOk();
        $this->assertNotNull(DB::table('verified_payments')->first()->refunded_at);
        Http::assertSent(fn ($request) => $request['payment[type]'] === 'payment_intent' && $request['payment[payment_intent]'] === 'pi_refunded');
    }

    public function test_failed_clover_lookup_returns_retryable_webhook_failure_without_payment_evidence(): void
    {
        [$family] = $this->familyFixture();
        config(['services.stripe.secret' => 'sk_test_verification']);
        $invoice = $this->stripeInvoice($family);
        unset($invoice['paid'], $invoice['paid_out_of_band']);
        Http::fake(['api.stripe.com/v1/invoice_payments*' => Http::response([], 503)]);
        $this->postStripeWebhook('invoice.paid', $invoice)->assertServerError();
        $this->assertDatabaseCount('verified_payments', 0);
    }

    private function fakeMeta(): void
    {
        $this->withCredentials();
        config([
            'services.meta.capi_enabled' => true,
            'services.meta.dataset_id' => 'verified-dataset',
            'services.meta.access_token' => 'verified-test-token',
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
    }

    private function familyFixture(): array
    {
        $family = Family::create(['name' => 'Payment evidence family']);
        $parent = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'parent',
            'onboarding_completed_at' => now(),
        ]);

        return [$family, $parent];
    }

    private function stripeCheckout(Family $family): array
    {
        return [
            'id' => 'cs_verified', 'livemode' => true, 'status' => 'complete',
            'payment_status' => 'paid', 'mode' => 'subscription',
            'invoice' => 'in_verified', 'subscription' => 'sub_verified',
            'client_reference_id' => (string) $family->id,
            'amount_total' => 400, 'currency' => 'eur', 'created' => now()->subMinute()->timestamp,
        ];
    }

    private function stripeInvoice(Family $family): array
    {
        return [
            'id' => 'in_verified', 'livemode' => true, 'paid' => true, 'status' => 'paid',
            'paid_out_of_band' => false, 'amount_paid' => 400, 'currency' => 'eur',
            'parent' => ['subscription_details' => [
                'subscription' => 'sub_verified', 'metadata' => ['family_id' => (string) $family->id],
            ]],
            'status_transitions' => ['paid_at' => now()->subMinute()->timestamp],
        ];
    }

    private function revenueCatEvent(): array
    {
        return [
            'type' => 'INITIAL_PURCHASE', 'environment' => 'PRODUCTION', 'period_type' => 'NORMAL',
            'transaction_id' => 'rc_transaction', 'original_transaction_id' => 'rc_original',
            'price_in_purchased_currency' => 4, 'currency' => 'EUR',
            'purchased_at_ms' => now()->subMinute()->getTimestampMs(),
        ];
    }

    private function confirmationUrl(string $provider = 'stripe'): string
    {
        return '/billing/confirmed-purchase?'.http_build_query([
            'provider' => $provider,
            'since' => now()->subMinutes(5)->getTimestampMs(),
        ]);
    }

    private function postStripeWebhook(string $type, array $object, bool $valid = true)
    {
        $payload = json_encode(['id' => 'evt_'.str_replace('.', '_', $type), 'type' => $type, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $valid ? 'whsec_verified_payments' : 'wrong_secret');

        return $this->call('POST', '/api/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }
}
