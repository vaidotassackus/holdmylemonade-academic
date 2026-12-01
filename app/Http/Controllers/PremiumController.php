<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\PremiumSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class PremiumController extends Controller
{
    /**
     * Show the premium settings page (localhost only)
     */
    public function index(Request $request)
    {
        $subscriptionEndsAt = null;
        $subscription = null;
        $user = $request->user();
        if ($user?->family_id) {
            $activeSubscription = PremiumSubscription::query()
                ->where('family_id', $user->family_id)
                ->active()
                ->orderByDesc('ends_at')
                ->orderByDesc('started_at')
                ->first();
            $subscriptionEndsAt = $activeSubscription?->ends_at?->toDateTimeString();

            if ($activeSubscription) {
                $subscription = [
                    'provider' => $activeSubscription->provider,
                    'store' => data_get($activeSubscription->metadata, 'store'),
                    'plan_name' => $activeSubscription->plan_name,
                    'status' => $activeSubscription->status,
                    'started_at' => $activeSubscription->started_at?->toDateTimeString(),
                    'ends_at' => $activeSubscription->ends_at?->toDateTimeString(),
                    'trial_ends_at' => $activeSubscription->trial_ends_at?->toDateTimeString(),
                ];
            }
        }

        return Inertia::render('Premium', [
            'stripeKey' => config('services.stripe.key'),
            'pricingTableId' => config('services.stripe.pricing_table_id'),
            'stripePortalEnabled' => (bool) config('services.stripe.secret'),
            'stripePriceIdMonthly' => config('services.stripe.price_id_monthly'),
            'stripePriceIdYearly' => config('services.stripe.price_id_yearly'),
            'isLocal' => app()->environment('local'),
            'subscriptionEndsAt' => $subscriptionEndsAt,
            'subscription' => $subscription,
        ]);
    }

    /**
     * Toggle premium status for the current user's family
     */
    public function toggle(Request $request)
    {
        // Only allow on localhost
        if (! app()->environment('local')) {
            abort(404);
        }
        $user = $request->user();

        // Check if user is a parent
        if ($user->role !== 'parent') {
            return redirect()->route('premium.index')
                ->with('error', 'Only parents can toggle premium status.');
        }

        // Check if user is the primary parent (from family_members table)
        $familyMember = \App\Models\FamilyMember::where('user_id', $user->id)
            ->where('family_id', $user->family_id)
            ->first();

        if (! $familyMember || ! $familyMember->is_primary) {
            return redirect()->route('premium.index')
                ->with('error', 'Only the primary parent can toggle premium status.');
        }

        // Get the family
        $family = \App\Models\Family::find($user->family_id);

        if (! $family) {
            return redirect()->route('premium.index')
                ->with('error', 'Family not found.');
        }

        // Toggle family premium via subscription record (keeps history)
        $activeSubscription = $family->premiumSubscriptions()
            ->active()
            ->latest('started_at')
            ->first();

        if ($activeSubscription) {
            $activeSubscription->status = 'canceled';
            $activeSubscription->canceled_at = now();
            $activeSubscription->ends_at = now();
            $activeSubscription->save();
        } else {
            $family->premiumSubscriptions()->create([
                'provider' => 'manual',
                'plan_name' => 'dev',
                'status' => 'active',
                'started_at' => now(),
            ]);
        }

        return redirect()->route('premium.index')
            ->with('success', 'Premium status updated for the entire family.');
    }

    public function portal(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'parent') {
            return redirect()->route('premium.index')
                ->with('error', 'Only parents can manage billing.');
        }

        $familyMember = \App\Models\FamilyMember::where('user_id', $user->id)
            ->where('family_id', $user->family_id)
            ->first();

        if (! $familyMember || ! $familyMember->is_primary) {
            return redirect()->route('premium.index')
                ->with('error', 'Only the primary parent can manage billing.');
        }

        $family = \App\Models\Family::find($user->family_id);
        if (! $family) {
            return redirect()->route('premium.index')
                ->with('error', 'Family not found.');
        }

        $stripeSecret = config('services.stripe.secret');
        if (! $stripeSecret) {
            return redirect()->route('premium.index')
                ->with('error', 'Stripe is not configured.');
        }

        $subscription = $family->premiumSubscriptions()
            ->active()
            ->latest('started_at')
            ->first();

        if (! $subscription || $subscription->provider !== 'stripe') {
            return redirect()->route('premium.index')
                ->with('error', 'No active Stripe subscription found.');
        }

        $customerId = data_get($subscription->metadata, 'stripe_customer_id');
        if (! $customerId && $subscription->provider_subscription_id) {
            $customerId = $this->fetchStripeCustomerId($subscription->provider_subscription_id, $stripeSecret);
            if ($customerId) {
                $metadata = $subscription->metadata ?? [];
                $metadata['stripe_customer_id'] = $customerId;
                $subscription->metadata = $metadata;
                $subscription->save();
            }
        }

        if (! $customerId) {
            return redirect()->route('premium.index')
                ->with('error', 'Stripe customer not found for this subscription.');
        }

        $response = Http::withBasicAuth($stripeSecret, '')
            ->asForm()
            ->post('https://api.stripe.com/v1/billing_portal/sessions', [
                'customer' => $customerId,
                'return_url' => url('/settings'),
            ]);

        if (! $response->successful()) {
            Log::warning('Stripe billing portal error', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            return redirect()->route('premium.index')
                ->with('error', 'Unable to open billing portal right now.');
        }

        $portalUrl = $response->json('url');
        if (! $portalUrl) {
            return redirect()->route('premium.index')
                ->with('error', 'Billing portal URL missing.');
        }

        return Inertia::location($portalUrl);
    }

    public function checkout(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'parent') {
            return redirect()->route('premium.index')
                ->with('error', 'Only parents can manage billing.');
        }

        $familyMember = \App\Models\FamilyMember::where('user_id', $user->id)
            ->where('family_id', $user->family_id)
            ->first();

        if (! $familyMember || ! $familyMember->is_primary) {
            return redirect()->route('premium.index')
                ->with('error', 'Only the primary parent can manage billing.');
        }

        $stripeSecret = config('services.stripe.secret');
        $priceMonthly = config('services.stripe.price_id_monthly');
        $priceYearly = config('services.stripe.price_id_yearly');
        $requestedPriceId = $request->input('price_id');
        $priceId = in_array($requestedPriceId, [$priceMonthly, $priceYearly], true)
            ? $requestedPriceId
            : $priceMonthly;

        if (! $stripeSecret || ! $priceMonthly || ! $priceYearly) {
            return redirect()->route('premium.index')
                ->with('error', 'Stripe is not configured.');
        }

        $response = Http::withBasicAuth($stripeSecret, '')
            ->asForm()
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'subscription',
                'line_items[0][price]' => $priceId,
                'line_items[0][quantity]' => 1,
                'success_url' => url('/stripe/success?session_id={CHECKOUT_SESSION_ID}'),
                'cancel_url' => url('/settings'),
                'client_reference_id' => $user->family_id ? (string) $user->family_id : null,
                'subscription_data[metadata][family_id]' => (string) $user->family_id,
                'customer_email' => $user->email,
                'allow_promotion_codes' => 'true',
            ]);

        if (! $response->successful()) {
            Log::warning('Stripe checkout session error', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            return redirect()->route('premium.index')
                ->with('error', 'Unable to start Stripe checkout.');
        }

        $checkoutUrl = $response->json('url');
        if (! $checkoutUrl) {
            return redirect()->route('premium.index')
                ->with('error', 'Stripe checkout URL missing.');
        }

        return Inertia::location($checkoutUrl);
    }

    public function stripeSuccess(Request $request)
    {
        $user = $request->user();
        $familyMember = FamilyMember::query()
            ->where('user_id', $user->id)
            ->where('family_id', $user->family_id)
            ->first();

        if (! $familyMember?->is_primary) {
            return redirect()->route('premium.index')
                ->with('error', 'Only the primary parent can confirm billing.');
        }

        $validated = $request->validate([
            'session_id' => ['required', 'string', 'max:255', 'regex:/\Acs_(?:test|live)_[A-Za-z0-9]+\z/'],
        ]);
        $sessionId = $validated['session_id'];

        $stripeSecret = config('services.stripe.secret');
        if (! $stripeSecret) {
            return redirect('/settings')
                ->with('error', 'Stripe is not configured.');
        }

        $response = Http::withBasicAuth($stripeSecret, '')
            ->get('https://api.stripe.com/v1/checkout/sessions/'.rawurlencode($sessionId));

        if (! $response->successful()) {
            Log::warning('Stripe session fetch failed', [
                'session_id' => $sessionId,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            return redirect('/settings')
                ->with('error', 'Unable to verify Stripe session.');
        }

        $session = $response->json();
        $ownsSession = (string) ($session['client_reference_id'] ?? '') === (string) $user->family_id;
        $completed = ($session['mode'] ?? null) === 'subscription'
            && ($session['status'] ?? null) === 'complete'
            && in_array($session['payment_status'] ?? null, ['paid', 'no_payment_required'], true)
            && ! empty($session['subscription']);

        if (! $ownsSession || ! $completed) {
            Log::warning('Stripe success session validation failed.', [
                'session_id' => $sessionId,
                'user_id' => $user->id,
                'family_id' => $user->family_id,
                'owns_session' => $ownsSession,
                'session_status' => $session['status'] ?? null,
                'payment_status' => $session['payment_status'] ?? null,
            ]);

            return redirect('/settings')
                ->with('error', 'Stripe payment could not be confirmed.');
        }

        // The signed Stripe webhook is the only endpoint that mutates premium access.
        app(\App\Services\VerifiedPaymentRecorder::class)->stripeCheckout($session);

        return redirect('/settings')
            ->with('success', 'Payment confirmed. Premium access is being activated.');
    }

    private function fetchStripeCustomerId(string $subscriptionId, string $secret): ?string
    {
        $response = Http::withBasicAuth($secret, '')
            ->get("https://api.stripe.com/v1/subscriptions/{$subscriptionId}");

        if (! $response->successful()) {
            Log::warning('Stripe subscription fetch failed', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            return null;
        }

        return $response->json('customer');
    }
}
