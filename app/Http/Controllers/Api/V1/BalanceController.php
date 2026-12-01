<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\WalletService;
use Illuminate\Http\Request;

class BalanceController extends Controller
{
    public function show(Request $request)
    {
        $u = $request->user();
        /** @var WalletService $wallet */
        $wallet = app(WalletService::class);

        return response()->json(['balance' => $u ? (int) $wallet->getBalance($u->id) : 0]);
    }
}
