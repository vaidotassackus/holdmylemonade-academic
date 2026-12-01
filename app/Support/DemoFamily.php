<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DemoFamily
{
    /**
     * One demo family per interface language.
     *
     * A single shared family meant a Lithuanian or German visitor who pressed
     * "try it" landed on a child called Mike with English goals, which is the
     * first thing many people ever see of the product.
     */
    public const LOCALES = ['en', 'lt', 'de'];

    public const FALLBACK_LOCALE = 'en';

    /**
     * The English family keeps the original addresses and name so existing rows,
     * sessions and reports are untouched.
     *
     * @return array{parent: string, mother: string, kid: string}
     */
    public static function emails(string $locale): array
    {
        $suffix = $locale === self::FALLBACK_LOCALE ? '' : '-'.$locale;

        return [
            'parent' => "demo-parent{$suffix}@holdmylemonade.com",
            'mother' => "demo-mother{$suffix}@holdmylemonade.com",
            'kid' => $locale === self::FALLBACK_LOCALE
                ? 'demo@holdmylemonade.com'
                : "demo-{$locale}@holdmylemonade.com",
        ];
    }

    public static function familyName(string $locale): string
    {
        return $locale === self::FALLBACK_LOCALE
            ? 'Demo Family'
            : 'Demo Family '.strtoupper($locale);
    }

    /**
     * Every demo address, so the growth report can keep these families out of the
     * real numbers without repeating the list.
     *
     * @return array<int, string>
     */
    public static function allEmails(): array
    {
        $emails = [];

        foreach (self::LOCALES as $locale) {
            $emails = array_merge($emails, array_values(self::emails($locale)));
        }

        return $emails;
    }

    /**
     * Keep the demo families out of a report query. families.is_demo is the one
     * mark of a demo family (the seeder sets it), so every count filters the
     * same way, on Eloquent and plain query builders alike.
     *
     * The demo is re-seeded every night, so without this it shows up as three
     * busy families with fresh goals and rewards in every statistic.
     *
     * Rows without a family stay in: a bare NOT IN would drop them, because
     * NULL NOT IN (...) is never true in SQL.
     *
     * @template TQuery of Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function excludeFrom(Builder $query, string $column = 'family_id'): Builder
    {
        return $query->where(function ($query) use ($column): void {
            $query->whereNull($column)
                ->orWhereNotIn($column, DB::table('families')->where('is_demo', true)->select('id'));
        });
    }

    public static function resolveLocale(?string $locale): string
    {
        return in_array($locale, self::LOCALES, true) ? $locale : self::FALLBACK_LOCALE;
    }
}
