<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeaderboardController extends Controller
{
    public function family(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->family_id, 403);

        $rows = DB::table('users as users')
            ->leftJoin('wallet_transactions as transactions', 'transactions.user_id', '=', 'users.id')
            ->where('users.family_id', $user->family_id)
            ->where('users.role', 'kid')
            ->select([
                'users.id',
                'users.name',
                DB::raw('COALESCE(SUM(transactions.amount), 0) as balance'),
            ])
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('balance')
            ->orderBy('users.id')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'balance' => (int) $row->balance,
            ]);

        return response()->json($rows);
    }
}
