<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Services\DashboardCache;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DashboardPremiumOfferController extends Controller
{
    public function markShown(Request $request): Response
    {
        $familyId = (int) $request->user()->family_id;

        Family::query()
            ->whereKey($familyId)
            ->whereNull('dashboard_premium_offer_shown_at')
            ->update(['dashboard_premium_offer_shown_at' => now()]);

        app(DashboardCache::class)->invalidate($familyId);

        return response()->noContent();
    }
}
