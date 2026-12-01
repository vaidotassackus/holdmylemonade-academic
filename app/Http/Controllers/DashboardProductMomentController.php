<?php

namespace App\Http\Controllers;

use App\Models\ProductMomentImpression;
use App\Services\DashboardCache;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class DashboardProductMomentController extends Controller
{
    public function markShown(Request $request): Response
    {
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['near_reward', 'comeback'])],
            'subject_key' => ['required', 'string', 'max:120'],
        ]);
        $user = $request->user();
        $familyId = (int) $user->family_id;
        abort_unless($familyId > 0 && in_array($user->role, ['parent', 'kid'], true), 403);

        $audienceKey = ProductMomentImpression::audienceKey($user);
        $fingerprint = ProductMomentImpression::fingerprint(
            $familyId,
            $audienceKey,
            $validated['type'],
            $validated['subject_key'],
        );

        ProductMomentImpression::query()->firstOrCreate(
            ['fingerprint' => $fingerprint],
            [
                'family_id' => $familyId,
                'audience_key' => $audienceKey,
                'moment_type' => $validated['type'],
                'subject_key' => $validated['subject_key'],
                'shown_at' => now(),
            ],
        );

        app(DashboardCache::class)->invalidate($familyId);

        return response()->noContent();
    }
}
