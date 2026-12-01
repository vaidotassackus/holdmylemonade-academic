<?php

namespace App\Support;

use Illuminate\Support\Arr;

/**
 * Reads page titles and descriptions from the frontend's vue-i18n files, so
 * the server-rendered HTML carries the same text the browser shows.
 *
 * tests/js/i18n-meta-text.test.mjs keeps these strings free of vue-i18n
 * syntax, so they can be used as written.
 */
final class SeoTranslations
{
    /** @var array<string, array<string, mixed>> */
    private static array $messages = [];

    /**
     * @return array{metaTitle: ?string, metaDescription: ?string}
     */
    public static function meta(string $prefix, string $locale): array
    {
        return [
            'metaTitle' => self::get("{$prefix}.metaTitle", $locale),
            'metaDescription' => self::get("{$prefix}.metaDescription", $locale),
        ];
    }

    /**
     * Flat keys such as "home.metaTitle" and nested ones such as
     * "static.contact.metaTitle" both resolve, falling back to English like
     * the frontend does.
     */
    public static function get(string $key, string $locale): ?string
    {
        foreach (array_unique([$locale, 'en']) as $candidate) {
            $value = Arr::get(self::messages($candidate), $key);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function messages(string $locale): array
    {
        if (! preg_match('/^[a-z]{2}$/', $locale)) {
            return [];
        }

        return self::$messages[$locale] ??= self::load(resource_path("js/i18n/{$locale}.json"));
    }

    /**
     * @return array<string, mixed>
     */
    private static function load(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
