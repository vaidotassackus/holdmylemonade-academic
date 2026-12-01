<?php

namespace App\Services;

use App\Http\Middleware\CaptureMarketingAttribution;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class FamilyCampaignAttributionRecorder
{
    public const RULE = 'session_last_touch_30d_v1';

    /**
     * Call only inside the transaction that creates a new parent and family.
     * No row means unknown; subsequent logins must never backfill attribution.
     */
    public function recordRegistration(int $familyId, Request $request): void
    {
        if (! $request->hasSession()
            || $request->cookie('hml_meta_consent') !== 'accepted'
            || $request->session()->get('demo_mode')
            || $this->isNativeRequest($request)) {
            return;
        }

        // Do not fall back to an earlier paid touch if the latest one is unknown.
        $touch = data_get(CaptureMarketingAttribution::current($request), 'latest_touch');
        $query = is_array($touch) ? ($touch['query'] ?? null) : null;
        if (! is_array($query)) {
            return;
        }

        $campaignCode = $query['utm_campaign'] ?? null;
        $variantCode = $query['utm_content'] ?? null;
        $campaigns = config('growth.campaigns', []);
        $campaign = is_string($campaignCode) ? ($campaigns[$campaignCode] ?? null) : null;
        if (! is_array($campaign)
            || ($query['utm_source'] ?? null) !== $campaign['source']
            || ($query['utm_medium'] ?? null) !== $campaign['medium']
            || ! in_array($variantCode, $campaign['variants'], true)) {
            return;
        }

        $capturedAt = $touch['captured_at'] ?? null;
        if (! is_string($capturedAt) || $capturedAt === '') {
            return;
        }

        try {
            $touchedAt = CarbonImmutable::parse($capturedAt)->utc();
        } catch (InvalidArgumentException) {
            return;
        }

        // Session touches and database timestamps have whole-second precision.
        $now = CarbonImmutable::now('UTC')->startOfSecond();
        if ($touchedAt->isAfter($now) || $touchedAt->isBefore($now->subDays(30))) {
            return;
        }

        // During a rolling deployment the code can arrive before its migration.
        if (! Schema::hasTable('family_campaign_attributions')) {
            return;
        }

        DB::table('family_campaign_attributions')->insertOrIgnore([
            'family_id' => $familyId,
            'campaign_code' => $campaignCode,
            'variant_code' => $variantCode,
            'attribution_rule' => self::RULE,
            'touched_at' => $touchedAt,
            'created_at' => $now,
        ]);
    }

    private function isNativeRequest(Request $request): bool
    {
        $source = $request->query('hml_source');

        return in_array($request->input('app'), ['ios', 'android'], true)
            || $request->session()->get('oauth_app_bridge', false)
            || (is_string($source) && in_array(strtolower($source), ['native_app', 'ios_app', 'android_app'], true))
            || strtolower((string) $request->header('X-HML-Client', '')) === 'app'
            || $request->header('X-Device-Token') !== null
            || preg_match('/HoldMyLemonadeApp\/(?:ios|android)/i', (string) $request->userAgent()) === 1;
    }
}
