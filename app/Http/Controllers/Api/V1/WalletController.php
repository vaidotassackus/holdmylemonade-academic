<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function show(Request $req)
    {
        $user = $req->user();
        abort_unless($user, 401);

        $wallet = app(WalletService::class);

        return response()->json([
            'user_id' => $user->id,
            'balance' => $wallet->getBalance($user->id),
            'transactions' => WalletTransaction::query()
                ->where('user_id', $user->id)
                ->latest()
                ->limit(50)
                ->get(['id', 'amount', 'reason', 'created_by', 'meta', 'created_at', 'updated_at']),
        ]);
    }
}
