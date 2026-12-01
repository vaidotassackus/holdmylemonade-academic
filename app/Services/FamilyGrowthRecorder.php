<?php

namespace App\Services;

use App\Http\Middleware\ApiLocale;
use App\Support\GrowthLanding;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FamilyGrowthRecorder
{
    private static bool $landingColumns = false;

    public function attributes(int $familyId, string $event, string $subjectType, int $subjectId, DateTimeInterface|string $at, string $provenance = 'live'): array
    {
        $occurredAt = CarbonImmutable::parse($at)->utc()->format('Y-m-d H:i:s');
        $request = $this->liveRequest($provenance);
        $platform = 'unknown';
        $entry = null;
        $landing = null;
        if ($request) {
            $platform = self::platformFor($request);
            $candidate = $request->hasSession() ? $request->session()->get('growth_entry_point') : null;
            if (in_array($candidate, ['article_routine', 'smart_goal_generator', 'home'], true)) {
                $entry = $candidate;
            }
            // Only the registration says where the family came from; later events would repeat it.
            if ($event === 'family_registered' && self::hasLandingColumns()) {
                $landing = GrowthLanding::current($request);
            }
        }

        return array_merge($landing ? ['landing_type' => $landing['type'], 'landing_path' => $landing['path']] : [], [
            'family_id' => $familyId,
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'occurred_at' => $occurredAt,
            'provenance' => $provenance,
            'platform' => $platform,
            'entry_point' => $entry,
            'event_key' => hash('sha256', implode('|', [$familyId, $event, $subjectType, $subjectId, $occurredAt])),
            'created_at' => now()->utc()->toDateTimeString(),
        ]);
    }

    /** The web or API request behind a live event; none for imports, commands and queued jobs. */
    protected function liveRequest(string $provenance): ?Request
    {
        return $provenance === 'live' && ! app()->runningInConsole() && app()->bound('request') ? request() : null;
    }

    /**
     * New code can serve requests before the additive migration has run. A missing column is
     * checked again next time; only a found one is remembered.
     */
    private static function hasLandingColumns(): bool
    {
        return self::$landingColumns = self::$landingColumns
            || (Schema::hasColumn('family_growth_events', 'landing_type') && Schema::hasColumn('family_growth_events', 'landing_path'));
    }

    /**
     * Where a live action came from: ios_v2 / android_v2 (the native v2 apps and their widgets,
     * by their X-HML-Client header), ios / android (the v1 app, by its User-Agent or hml_source),
     * native_unknown (an app that does not say which) or web.
     */
    public static function platformFor(Request $request): string
    {
        $client = (string) $request->header(ApiLocale::CLIENT_HEADER, '');
        if (preg_match('/^'.preg_quote(ApiLocale::NATIVE_CLIENT_PREFIX, '/').'(ios|android)/i', $client, $match)) {
            return strtolower($match[1]).'_v2';
        }

        $agent = (string) $request->userAgent();
        $source = (string) $request->query('hml_source');
        $platform = preg_match('/HoldMyLemonadeApp\/android/i', $agent) || $source === 'android_app'
            ? 'android'
            : (preg_match('/HoldMyLemonadeApp\/ios/i', $agent) || $source === 'ios_app' ? 'ios' : 'web');
        if ($source === 'native_app' || ($client === 'app' && $platform === 'web')) {
            $platform = 'native_unknown';
        }

        return $platform;
    }

    public function record(int $familyId, string $event, string $subjectType, int $subjectId, DateTimeInterface|string $at): void
    {
        // Rolling deployments can boot old/new workers before the additive migration completes.
        if (! Schema::hasTable('family_growth_events')) {
            return;
        }

        DB::table('family_growth_events')->insertOrIgnore($this->attributes($familyId, $event, $subjectType, $subjectId, $at));
    }
}
