<?php

namespace App\Http\Controllers;

use App\Services\VerifiedPaymentRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ConfirmedPurchaseController extends Controller
{
    public function __invoke(Request $request, VerifiedPaymentRecorder $payments)
    {
        abort_unless($request->user()?->role === 'parent' && $request->user()?->family_id, 403);
        $data = $request->validate([
            'provider' => ['required', Rule::in(['stripe', 'revenuecat'])],
            'since' => ['required', 'integer', 'min:1', 'max:'.now()->addMinute()->getTimestampMs()],
        ]);
        $since = CarbonImmutable::createFromTimestampMsUTC((int) $data['since']);
        abort_if($since < now()->subDay() || $since > now()->addMinute(), 422);
        $payment = DB::table('verified_payments')->where('family_id', $request->user()->family_id)
            ->where('provider', $data['provider'])->where('paid_at', '>=', $since)
            ->where('paid_at', '<=', now())
            ->whereNull('refunded_at')->orderByDesc('paid_at')->first();

        return response()->json(['purchase' => $payment ? $payments->clientPayload($payment) : null])
            ->header('Cache-Control', 'private, no-store');
    }
}
