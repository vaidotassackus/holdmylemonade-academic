<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table): void {
            if (! Schema::hasColumn('families', 'country_code')) {
                $table->string('country_code', 2)->nullable()->after('default_locale')->index();
            }

            if (! Schema::hasColumn('families', 'country_source')) {
                $table->string('country_source', 32)->nullable()->after('country_code');
            }

            if (! Schema::hasColumn('families', 'country_inferred_at')) {
                $table->timestamp('country_inferred_at')->nullable()->after('country_source');
            }
        });

        $this->backfillFromExistingSignals();
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table): void {
            foreach (['country_inferred_at', 'country_source', 'country_code'] as $column) {
                if (Schema::hasColumn('families', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function backfillFromExistingSignals(): void
    {
        if (! Schema::hasColumn('families', 'country_code')) {
            return;
        }

        DB::table('families')
            ->select(['id', 'default_locale', 'country_code'])
            ->whereNull('country_code')
            ->orderBy('id')
            ->chunkById(250, function ($families): void {
                foreach ($families as $family) {
                    $inference = $this->inferForFamily((int) $family->id, $family->default_locale ?? null);
                    if (! $inference) {
                        continue;
                    }

                    DB::table('families')
                        ->where('id', $family->id)
                        ->whereNull('country_code')
                        ->update([
                            'country_code' => $inference['country_code'],
                            'country_source' => $inference['country_source'],
                            'country_inferred_at' => now(),
                        ]);
                }
            });
    }

    /**
     * @return array{country_code: string, country_source: string}|null
     */
    private function inferForFamily(int $familyId, ?string $locale): ?array
    {
        $countryFromTimezone = $this->mostCommonCountryFromFamilyTimezones($familyId);
        if ($countryFromTimezone) {
            return [
                'country_code' => $countryFromTimezone,
                'country_source' => 'timezone',
            ];
        }

        $countryFromLocale = $this->countryFromLocale($locale);
        if ($countryFromLocale) {
            return [
                'country_code' => $countryFromLocale,
                'country_source' => 'locale',
            ];
        }

        return null;
    }

    private function mostCommonCountryFromFamilyTimezones(int $familyId): ?string
    {
        if (
            ! Schema::hasTable('users') ||
            ! Schema::hasColumn('users', 'family_id') ||
            ! Schema::hasColumn('users', 'timezone')
        ) {
            return null;
        }

        $counts = [];
        foreach (DB::table('users')->where('family_id', $familyId)->whereNotNull('timezone')->pluck('timezone') as $timezone) {
            $countryCode = $this->countryFromTimezone((string) $timezone);
            if (! $countryCode) {
                continue;
            }

            $counts[$countryCode] = ($counts[$countryCode] ?? 0) + 1;
        }

        if ($counts === []) {
            return null;
        }

        arsort($counts);

        return array_key_first($counts);
    }

    private function countryFromTimezone(?string $timezone): ?string
    {
        if (! $timezone || ! in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            return null;
        }

        $location = (new \DateTimeZone($timezone))->getLocation();
        $countryCode = is_array($location) ? ($location['country_code'] ?? null) : null;

        return $this->normalizeCountryCode($countryCode);
    }

    private function countryFromLocale(?string $locale): ?string
    {
        $parts = preg_split('/[-_]/', strtolower((string) $locale));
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
};
