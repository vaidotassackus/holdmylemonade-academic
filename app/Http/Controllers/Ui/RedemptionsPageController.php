<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\AwardRedemption;
use Illuminate\Http\Request;

class RedemptionsPageController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'parent', 403);

        $pending = AwardRedemption::with(['award', 'child'])
            ->where('family_id', $request->user()->family_id)
            ->where('status', 'pending')
            ->latest()
            ->get()
            ->map(function (AwardRedemption $redemption) {
                $price = (int) ($redemption->award?->price_lemo ?? $redemption->award_price_lemo ?? 0);

                return [
                    'id' => $redemption->id,
                    'reward_id' => $redemption->award_id,
                    'user_id' => $redemption->child_id,
                    'status' => $redemption->status,
                    'created_at' => optional($redemption->created_at)->toIso8601String(),
                    'reward' => [
                        'id' => $redemption->award_id,
                        'title' => $redemption->award?->title ?? $redemption->award_title,
                        'price' => $price,
                    ],
                    'child' => $redemption->child ? [
                        'id' => $redemption->child->id,
                        'name' => $redemption->child->name,
                    ] : null,
                ];
            })
            ->values();

        return inertia('Redemptions/Index', [
            'pending' => $pending,
        ]);
    }
}
