<?php

namespace App\Services;

use App\Models\Family;
use App\Models\PremiumSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class VerifiedPaymentRecorder
{
    public function stripeCheckout(array $session): void
    {
        if (($session['livemode'] ?? false) !== true || ($session['payment_status'] ?? '') !== 'paid' || ($session['mode'] ?? '') !== 'subscription' || ($session['status'] ?? '') !== 'complete') {
            return;
        }
        $invoice = $this->identifier($session['invoice'] ?? null);
        $subscription = $this->identifier($session['subscription'] ?? null);
        $familyId = filter_var($session['client_reference_id'] ?? null, FILTER_VALIDATE_INT);
        if (! $invoice || ! $subscription || ! $familyId) {
            return;
        }
        $currency = strtoupper((string) ($session['currency'] ?? ''));
        $amount = $this->stripeAmount($session['amount_total'] ?? null, $currency);
        $this->record($familyId, 'stripe', $invoice, $subscription, $amount, $currency, 'checkout', CarbonImmutable::createFromTimestampUTC($session['created'] ?? time()));
    }

    public function stripeInvoice(array $invoice): void
    {
        if (($invoice['livemode'] ?? false) !== true || (array_key_exists('paid', $invoice) && $invoice['paid'] !== true) || ($invoice['status'] ?? '') !== 'paid' || ! empty($invoice['paid_out_of_band'])) {
            return;
        }
        $subscription = $this->identifier($invoice['subscription'] ?? data_get($invoice, 'parent.subscription_details.subscription'));
        $id = $this->identifier($invoice['id'] ?? null);
        if (! $subscription || ! $id) {
            return;
        }
        $familyId = PremiumSubscription::where('provider', 'stripe')->where('provider_subscription_id', $subscription)->value('family_id')
            ?: data_get($invoice, 'parent.subscription_details.metadata.family_id')
            ?: data_get($invoice, 'subscription_details.metadata.family_id');
        $currency = strtoupper((string) ($invoice['currency'] ?? ''));
        $amount = $invoice['amount_paid'] ?? null;
        if (! array_key_exists('paid', $invoice)) {
            // Basil/Clover removed paid and paid_out_of_band. Only count money
            // allocated by Stripe payments, not manually marked paid invoices.
            $amount = 0;
            foreach ($this->stripeInvoicePayments(['invoice' => $id]) as $payment) {
                if (($payment['status'] ?? '') === 'paid'
                    && in_array(data_get($payment, 'payment.type'), ['payment_intent', 'charge'], true)
                    && strtoupper((string) ($payment['currency'] ?? '')) === $currency) {
                    $amount += max(0, (int) ($payment['amount_paid'] ?? 0));
                }
            }
        }
        $this->record((int) $familyId, 'stripe', $id, $subscription, $this->stripeAmount($amount, $currency), $currency, 'invoice', CarbonImmutable::createFromTimestampUTC(data_get($invoice, 'status_transitions.paid_at') ?: time()));
    }

    public function stripeRefund(array $charge): void
    {
        if (($charge['livemode'] ?? false) !== true) {
            return;
        }
        $invoice = $this->identifier($charge['invoice'] ?? null);
        if ($invoice) {
            $this->refund('stripe', $invoice, CarbonImmutable::now());

            return;
        }
        $intent = $this->identifier($charge['payment_intent'] ?? null);
        if (! $intent) {
            return;
        }
        // Modern Charge objects no longer carry invoice. Resolve the actual
        // relation using Stripe, never infer it from customer/family metadata.
        foreach ($this->stripeInvoicePayments(['payment[type]' => 'payment_intent', 'payment[payment_intent]' => $intent]) as $payment) {
            $invoice = $this->identifier($payment['invoice'] ?? null);
            if ($invoice) {
                $this->refund('stripe', $invoice, CarbonImmutable::now());
            }
        }
    }

    private function stripeInvoicePayments(array $query): array
    {
        $secret = (string) config('services.stripe.secret');
        if ($secret === '') {
            throw new \RuntimeException('Stripe payment verification is not configured.');
        }
        $payments = [];
        do {
            $response = Http::withToken($secret)->withHeaders(['Stripe-Version' => '2025-12-15.clover'])
                ->acceptJson()->timeout(10)->get('https://api.stripe.com/v1/invoice_payments', $query + ['limit' => 100])
                ->throw()->json();
            $batch = $response['data'] ?? [];
            $payments = array_merge($payments, $batch);
            $hasMore = $response['has_more'] ?? false;
            if ($hasMore) {
                $cursor = end($batch)['id'] ?? null;
                if (! $cursor || ($query['starting_after'] ?? null) === $cursor) {
                    throw new \RuntimeException('Incomplete Stripe payment evidence.');
                }
                $query['starting_after'] = $cursor;
            }
        } while ($hasMore);

        return $payments;
    }

    public function revenueCat(int $familyId, array $event): void
    {
        if (strtoupper((string) ($event['environment'] ?? '')) !== 'PRODUCTION') {
            return;
        }
        $transaction = $this->identifier($event['transaction_id'] ?? null);
        if (! $transaction) {
            return;
        }
        $type = strtoupper((string) ($event['type'] ?? ''));
        if ($type === 'CANCELLATION' && ($event['cancel_reason'] ?? '') === 'CUSTOMER_SUPPORT') {
            $this->refund('revenuecat', $transaction, CarbonImmutable::createFromTimestampMsUTC($event['event_timestamp_ms'] ?? (int) (microtime(true) * 1000)));

            return;
        }
        if (! in_array($type, ['INITIAL_PURCHASE', 'RENEWAL', 'NON_RENEWING_PURCHASE'], true) || strtoupper((string) ($event['period_type'] ?? '')) === 'TRIAL' || ! empty($event['is_family_share'])) {
            return;
        }
        $amount = $event['price_in_purchased_currency'] ?? null;
        $currency = strtoupper((string) ($event['currency'] ?? ''));
        // RevenueCat's `price` is USD, never assume it has the purchase currency.
        if ($amount === null && isset($event['price'])) {
            $amount = $event['price'];
            $currency = 'USD';
        }
        $subscription = $this->identifier($event['original_transaction_id'] ?? $transaction);
        $this->record($familyId, 'revenuecat', $transaction, $subscription, $amount, $currency, strtolower($type), CarbonImmutable::createFromTimestampMsUTC($event['purchased_at_ms'] ?? (int) (microtime(true) * 1000)));
    }

    public function refund(string $provider, string $transactionId, CarbonImmutable $at): void
    {
        $key = hash('sha256', $provider.'|'.$transactionId);
        DB::transaction(function () use ($key, $at) {
            DB::table('payment_refund_markers')->updateOrInsert(['analytics_id' => $key], ['refunded_at' => $at->utc()->toDateTimeString()]);
            DB::table('verified_payments')->where('analytics_id', $key)->update(['refunded_at' => $at->utc()->toDateTimeString(), 'updated_at' => now()]);
        });
    }

    public function clientPayload(object $payment): array
    {
        return [
            'transaction_id' => $payment->analytics_id,
            'provider' => $payment->provider,
            'value' => (float) $payment->amount,
            'currency' => $payment->currency,
        ];
    }

    private function record(int $familyId, string $provider, string $transaction, string $subscription, mixed $amount, string $currency, string $kind, CarbonImmutable $at): void
    {
        if (! $familyId || ! is_numeric($amount) || ! is_finite((float) $amount) || (float) $amount <= 0 || ! preg_match('/^[A-Z]{3}$/', $currency) || ! Family::whereKey($familyId)->exists()) {
            return;
        }
        $key = hash('sha256', $provider.'|'.$transaction);
        DB::transaction(function () use ($key, $familyId, $provider, $transaction, $subscription, $amount, $currency, $kind, $at) {
            DB::table('verified_payments')->insertOrIgnore([
                'family_id' => $familyId, 'provider' => $provider,
                'transaction_id' => $transaction, 'subscription_id' => $subscription,
                'analytics_id' => $key, 'amount' => number_format((float) $amount, 4, '.', ''),
                'currency' => $currency, 'kind' => $kind, 'paid_at' => $at->utc()->toDateTimeString(),
                'refunded_at' => DB::table('payment_refund_markers')->where('analytics_id', $key)->value('refunded_at'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    private function stripeAmount(mixed $amount, string $currency): ?float
    {
        if (! is_numeric($amount)) {
            return null;
        }
        $zeroDecimal = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
        $divisor = in_array($currency, $zeroDecimal, true) ? 1 : (in_array($currency, ['BHD', 'JOD', 'KWD', 'OMR', 'TND'], true) ? 1000 : 100);

        return (float) $amount / $divisor;
    }

    private function identifier(mixed $value): ?string
    {
        $value = is_array($value) ? ($value['id'] ?? null) : $value;

        return is_string($value) && $value !== '' && strlen($value) <= 191 ? $value : null;
    }
}
