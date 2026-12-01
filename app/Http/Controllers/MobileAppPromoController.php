<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MobileAppPromoController extends Controller
{
    public function markShown(Request $request): Response
    {
        $request->user()
            ->newQuery()
            ->whereKey($request->user()->getKey())
            ->whereNull('mobile_app_promo_shown_at')
            ->update(['mobile_app_promo_shown_at' => now()]);

        return response()->noContent();
    }
}
