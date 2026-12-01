<?php

namespace App\Services;

use App\Http\Middleware\CaptureMarketingAttribution;
use App\Support\AnalyticsPathSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MetaConversionsApiService
{
    private const META_CONSENT_COOKIE = 'hml_meta_consent';

    private const EVENT_MAP = [
        'page_view' => ['name' => 'PageView', 'standard' => true],
        'sign_up' => ['name' => 'CompleteRegistration', 'standard' => true],
        'purchase_start' => ['name' => 'InitiateCheckout', 'standard' => true],
        'purchase' => ['name' => 'Purchase', 'standard' => true],
        'onboarding_completed' => ['name' => 'HML_OnboardingCompleted', 'standard' => false],
        'onboarding_child_created' => ['name' => 'HML_OnboardingChildCreated', 'standard' => false],
        'onboarding_goal_created' => ['name' => 'HML_OnboardingGoalCreated', 'standard' => false],
        'onboarding_award_created' => ['name' => 'HML_OnboardingAwardCreated', 'standard' => false],
        'child_created' => ['name' => 'HML_ChildCreated', 'standard' => false],
        'goal_created' => ['name' => 'HML_GoalCreated', 'standard' => false],
        'award_created' => ['name' => 'HML_AwardCreated', 'standard' => false],
        'first_family_win' => ['name' => 'HML_FirstFamilyWin', 'standard' => false],
        'starter_pack_installed' => ['name' => 'HML_StarterPackInstalled', 'standard' => false],
        'article_routine_activated' => ['name' => 'HML_ArticleRoutineActivated', 'standard' => false],
        'smart_goal_activated' => ['name' => 'HML_SmartGoalActivated', 'standard' => false],
    ];

    public function sendClientEvent(Request $request, string $eventName, array $params = [], ?string $eventId = null): void
    {
        if (! $this->shouldSend($request)) {
            return;
        }

        $mappedEvent = self::EVENT_MAP[$eventName] ?? null;
        if (! $mappedEvent) {
            return;
        }

        if ($eventName === 'purchase') {
            $payment = DB::table('verified_payments')
                ->where('family_id', $request->user()?->family_id)
                ->where('analytics_id', (string) ($params['transaction_id'] ?? ''))
                ->where('paid_at', '<=', now())
                ->whereNull('refunded_at')->first();
            if (! $payment) {
                return;
            }
            $params = array_merge($params, app(VerifiedPaymentRecorder::class)->clientPayload($payment));
            $eventId = 'hml_purchase_'.$payment->analytics_id;
        }

        $datasetId = (string) config('services.meta.dataset_id');
        $accessToken = (string) config('services.meta.access_token');
        $graphVersion = trim((string) config('services.meta.graph_version', 'v25.0'), '/');

        $payload = [
            'data' => [[
                'event_name' => $mappedEvent['name'],
                'event_time' => time(),
                'event_id' => $eventId ?: $this->buildEventId($eventName),
                'action_source' => 'website',
                'event_source_url' => $this->eventSourceUrl($params),
                'user_data' => $this->userData($request),
                'custom_data' => $this->customData($request, $params),
            ]],
            'access_token' => $accessToken,
        ];

        $testEventCode = (string) config('services.meta.test_event_code');
        if ($testEventCode !== '') {
            $payload['test_event_code'] = $testEventCode;
        }

        try {
            $response = Http::timeout(2)
                ->acceptJson()
                ->asJson()
                ->post("https://graph.facebook.com/{$graphVersion}/{$datasetId}/events", $payload);

            if ($response->failed()) {
                Log::warning('meta_capi_event_failed', [
                    'event_name' => $eventName,
                    'mapped_event_name' => $mappedEvent['name'],
                    'status' => $response->status(),
                    'body' => mb_substr($response->body(), 0, 500),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('meta_capi_event_exception', [
                'event_name' => $eventName,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function shouldSend(Request $request): bool
    {
        return (bool) config('services.meta.capi_enabled', true)
            && (string) config('services.meta.dataset_id') !== ''
            && (string) config('services.meta.access_token') !== ''
            && $this->hasMarketingConsent($request)
            && ! $this->isKidAccount($request)
            && ! $this->isNativeAppRequest($request);
    }

    private function isKidAccount(Request $request): bool
    {
        return $request->user()?->isKid() === true;
    }

    private function hasMarketingConsent(Request $request): bool
    {
        if ($request->cookie(self::META_CONSENT_COOKIE) === 'accepted') {
            return true;
        }

        $cookieHeader = (string) $request->headers->get('cookie', '');
        foreach (explode(';', $cookieHeader) as $cookie) {
            [$name, $value] = array_pad(explode('=', trim($cookie), 2), 2, '');
            if ($name === self::META_CONSENT_COOKIE && urldecode($value) === 'accepted') {
                return true;
            }
        }

        return false;
    }

    private function userData(Request $request): array
    {
        return array_filter([
            'client_ip_address' => $request->ip(),
            'client_user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'fbp' => $this->cookieValue($request, '_fbp'),
            'fbc' => $this->cookieValue($request, '_fbc')
                ?: data_get(CaptureMarketingAttribution::current($request), 'latest_touch.fbc'),
        ], fn ($value) => is_string($value) ? $value !== '' : $value !== null);
    }

    private function customData(Request $request, array $params): array
    {
        $customData = [];

        foreach ($params as $key => $value) {
            $normalizedKey = $this->normalizeKey((string) $key);

            if (! $this->isSafeCustomDataKey($normalizedKey)) {
                continue;
            }

            $normalizedValue = $this->normalizeValue($value);
            if ($normalizedValue !== null) {
                $customData[$normalizedKey] = $normalizedValue;
            }
        }

        foreach ($this->flattenAttribution(CaptureMarketingAttribution::current($request)) as $key => $value) {
            $customData[$key] = $value;
        }

        return $customData;
    }

    private function flattenAttribution(array $attribution): array
    {
        $flattened = [];

        foreach (['first_touch', 'latest_touch'] as $touchKey) {
            $touch = $attribution[$touchKey] ?? null;
            if (! is_array($touch)) {
                continue;
            }

            $prefix = $touchKey === 'first_touch' ? 'first' : 'latest';
            foreach (($touch['query'] ?? []) as $key => $value) {
                $normalizedKey = $this->normalizeKey($prefix.'_'.$key);
                $normalizedValue = $this->normalizeValue($value);
                if ($normalizedValue !== null && $this->isSafeCustomDataKey($normalizedKey)) {
                    $flattened[$normalizedKey] = $normalizedValue;
                }
            }

            foreach (['landing_path', 'referrer_host'] as $key) {
                $normalizedValue = $this->normalizeValue($touch[$key] ?? null);
                if ($normalizedValue !== null) {
                    $flattened[$this->normalizeKey($prefix.'_'.$key)] = $normalizedValue;
                }
            }
        }

        return $flattened;
    }

    private function eventSourceUrl(array $params): string
    {
        $raw = (string) ($params['page_location'] ?? $params['path'] ?? config('app.url'));
        $sanitized = AnalyticsPathSanitizer::sanitize($raw);

        if (Str::startsWith($sanitized, ['http://', 'https://'])) {
            return $sanitized;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($sanitized, '/');
    }

    private function normalizeKey(string $key): string
    {
        $key = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $key) ?? $key;
        $key = preg_replace('/[^a-z0-9_]+/i', '_', $key) ?? $key;

        return trim(Str::lower($key), '_');
    }

    private function isSafeCustomDataKey(string $key): bool
    {
        if ($key === '' || in_array($key, ['meta_event_id', 'event_id'], true)) {
            return false;
        }

        return preg_match('/(?:email|username|name|title|token|password|signature|hash|family_id|user_id|child_id)$/i', $key) !== 1;
    }

    private function normalizeValue(mixed $value): bool|float|int|string|null
    {
        if (is_bool($value) || is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return is_finite($value) ? $value : null;
        }

        if (is_string($value)) {
            $value = trim($value);

            return $value !== '' ? mb_substr($value, 0, 120) : null;
        }

        return null;
    }

    private function cookieValue(Request $request, string $name): ?string
    {
        $value = $request->cookie($name);

        return is_string($value) && $value !== ''
            ? mb_substr($value, 0, 255)
            : null;
    }

    private function buildEventId(string $eventName): string
    {
        return 'hml_'.$this->normalizeKey($eventName).'_'.Str::uuid();
    }

    private function isNativeAppRequest(Request $request): bool
    {
        $source = strtolower((string) $request->query('hml_source', ''));
        $client = strtolower((string) $request->header('X-HML-Client', ''));

        return in_array($source, ['native_app', 'ios_app', 'android_app'], true)
            || $client === 'app'
            || $request->header('X-Device-Token') !== null
            || preg_match('/HoldMyLemonadeApp\/(?:ios|android)/i', (string) $request->userAgent()) === 1;
    }
}
