<?php

namespace App\Services;

use App\Models\Family;
use App\Models\User;
use Illuminate\Http\Request;

class FamilyCountryInferenceService
{
    private const SOURCE_PRIORITIES = [
        'geo_header' => 100,
        'timezone' => 80,
        'locale' => 20,
    ];

    /**
     * @return array{country_code: string, country_source: string}|null
     */
    public function infer(Request $request, ?string $timezone = null, ?string $locale = null): ?array
    {
        $countryCode = $this->countryFromHeaders($request);
        if ($countryCode) {
            return [
                'country_code' => $countryCode,
                'country_source' => 'geo_header',
            ];
        }

        $countryCode = $this->countryFromTimezone($timezone);
        if ($countryCode) {
            return [
                'country_code' => $countryCode,
                'country_source' => 'timezone',
            ];
        }

        $countryCode = $this->countryFromLocale($locale);
        if ($countryCode) {
            return [
                'country_code' => $countryCode,
                'country_source' => 'locale',
            ];
        }

        return null;
    }

    public function applyToUserFamily(Request $request, User $user, ?string $timezone = null, ?string $locale = null): void
    {
        if (! $user->family_id) {
            return;
        }

        $inference = $this->infer($request, $timezone ?: $user->timezone, $locale ?: $user->last_locale);
        if (! $inference) {
            return;
        }

        $family = $user->relationLoaded('family')
            ? $user->family
            : Family::query()->find($user->family_id);

        if (! $family) {
            return;
        }

        if (! $this->shouldApply($family, $inference['country_source'], $inference['country_code'])) {
            return;
        }

        $family->forceFill([
            'country_code' => $inference['country_code'],
            'country_source' => $inference['country_source'],
            'country_inferred_at' => now(),
        ])->saveQuietly();
    }

    public function countryFromTimezone(?string $timezone): ?string
    {
        if (! $timezone || ! in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            return null;
        }

        $location = (new \DateTimeZone($timezone))->getLocation();
        $countryCode = is_array($location) ? ($location['country_code'] ?? null) : null;

        return $this->normalizeCountryCode($countryCode);
    }

    public function countryFromLocale(?string $locale): ?string
    {
        $locale = strtolower((string) $locale);
        $parts = preg_split('/[-_]/', $locale);
        $region = $this->normalizeCountryCode($parts[1] ?? null);
        if ($region) {
            return $region;
        }

        $language = $parts[0] ?? '';

        return match ($language) {
            'lt' => 'LT',
            'de' => 'DE',
            default => null,
        };
    }

    private function countryFromHeaders(Request $request): ?string
    {
        foreach ([
            'CF-IPCountry',
            'CloudFront-Viewer-Country',
            'X-Vercel-IP-Country',
            'X-AppEngine-Country',
            'X-Country-Code',
            'X-Geo-Country',
            'X-Client-Country',
        ] as $header) {
            $countryCode = $this->normalizeCountryCode($request->headers->get($header));
            if ($countryCode) {
                return $countryCode;
            }
        }

        return null;
    }

    /**
     * @param  array{country_code: string, country_source: string}  $inference
     */
    public function shouldApply(Family $family, string $source, string $countryCode): bool
    {
        if (! $family->country_code) {
            return true;
        }

        if ($family->country_code === $countryCode && $family->country_source === $source) {
            return false;
        }

        return $this->priority($source) > $this->priority($family->country_source);
    }

    private function priority(?string $source): int
    {
        return self::SOURCE_PRIORITIES[$source ?? ''] ?? 0;
    }

    private function normalizeCountryCode(?string $countryCode): ?string
    {
        $countryCode = strtoupper(trim((string) $countryCode));

        if (! preg_match('/^[A-Z]{2}$/', $countryCode)) {
            return null;
        }

        return in_array($countryCode, ['A1', 'A2', 'EU', 'T1', 'XX'], true)
            ? null
            : $countryCode;
    }
}
