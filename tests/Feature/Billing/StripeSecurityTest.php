<?php

namespace Tests\Feature\Billing;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\PremiumSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StripeSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_stripe_success_requires_authentication(): void
    {
        $this->get('/stripe/success?session_id=cs_test_valid123')
            ->assertRedirect(route('login'));
    }

    public function test_stripe_success_only_confirms_a_completed_session_for_the_current_family(): void
    {
        [$family, $parent] = $this->primaryParentFixture();
        config(['services.stripe.secret' => 'sk_test_secret']);

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/*' => Http::response([
                'id' => 'cs_test_valid123',
                'mode' => 'subscription',
                'status' => 'complete',
                'payment_status' => 'paid',
                'client_reference_id' => (string) $family->id,
                'subscription' => 'sub_valid123',
            ]),
        ]);

        $this->actingAs($parent)
            ->get('/stripe/success?session_id=cs_test_valid123')
            ->assertRedirect('/settings')
            ->assertSessionHas('success');

        $this->assertSame(0, PremiumSubscription::query()->count());
        $this->assertFalse((bool) $family->fresh()->is_premium);
        Http::assertSentCount(1);
    }

    public function test_stripe_success_rejects_another_familys_or_unpaid_session(): void
    {
        [$family, $parent] = $this->primaryParentFixture();
        $otherFamily = Family::query()->create(['name' => 'Other Family']);
        config(['services.stripe.secret' => 'sk_test_secret']);

        Http::fakeSequence()
            ->push([
                'id' => 'cs_test_other123',
                'mode' => 'subscription',
                'status' => 'complete',
                'payment_status' => 'paid',
                'client_reference_id' => (string) $otherFamily->id,
                'subscription' => 'sub_other123',
            ])
            ->push([
                'id' => 'cs_test_unpaid123',
                'mode' => 'subscription',
                'status' => 'open',
                'payment_status' => 'unpaid',
                'client_reference_id' => (string) $family->id,
                'subscription' => 'sub_unpaid123',
            ]);

        $this->actingAs($parent)
            ->get('/stripe/success?session_id=cs_test_other123')
            ->assertSessionHas('error');

        $this->actingAs($parent)
            ->get('/stripe/success?session_id=cs_test_unpaid123')
            ->assertSessionHas('error');

        $this->assertSame(0, PremiumSubscription::query()->count());
    }

    public function test_only_a_signed_paid_webhook_can_activate_premium(): void
    {
        [$family] = $this->primaryParentFixture();
        config(['services.stripe.webhook_secret' => 'whsec_test']);

        $unpaidPayload = $this->checkoutEvent($family, 'evt_unpaid', 'unpaid', 'open');
        $this->postSignedWebhook($unpaidPayload)->assertOk();
        $this->assertSame(0, PremiumSubscription::query()->count());

        $paidPayload = $this->checkoutEvent($family, 'evt_paid', 'paid', 'complete');
        $this->postSignedWebhook($paidPayload)->assertOk();

        $this->assertDatabaseHas('premium_subscriptions', [
            'family_id' => $family->id,
            'provider' => 'stripe',
            'provider_subscription_id' => 'sub_evt_paid',
            'status' => 'active',
        ]);
        $this->assertTrue((bool) $family->fresh()->is_premium);
    }

    private function primaryParentFixture(): array
    {
        $family = Family::query()->create(['name' => 'Billing Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        FamilyMember::query()->create([
            'family_id' => $family->id,
            'user_id' => $parent->id,
            'role_in_family' => 'father',
            'is_primary' => true,
        ]);

        return [$family, $parent];
    }

    private function checkoutEvent(Family $family, string $eventId, string $paymentStatus, string $status): string
    {
        return json_encode([
            'id' => $eventId,
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_'.$eventId,
                    'mode' => 'subscription',
                    'status' => $status,
                    'payment_status' => $paymentStatus,
                    'client_reference_id' => (string) $family->id,
                    'subscription' => 'sub_'.$eventId,
                    'customer' => 'cus_'.$eventId,
                ],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function postSignedWebhook(string $payload)
    {
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test');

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
