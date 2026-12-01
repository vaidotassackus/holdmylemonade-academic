<?php

namespace App\Support;

/**
 * Reads a sentence from the web's i18n files (resources/js/i18n) in the
 * request's language, with its {params} filled in. The native app gets
 * such texts ready from the API, so the wording lives in one place.
 */
class WebTranslations
{
    private const LOCALES = ['en', 'lt', 'de'];

    /** @var array<string, array<string, mixed>> */
    private static array $messages = [];

    /**
     * @param  array<string, mixed>  $params
     */
    public static function text(string $key, array $params = [], ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        if (! in_array($locale, self::LOCALES, true)) {
            $locale = 'en';
        }

        self::$messages[$locale] ??= json_decode(
            (string) file_get_contents(resource_path("js/i18n/{$locale}.json")),
            true,
        ) ?: [];

        $text = self::$messages[$locale][$key] ?? '';
        if (! is_string($text)) {
            return '';
        }

        foreach ($params as $name => $value) {
            if (is_scalar($value)) {
                $text = str_replace('{'.$name.'}', (string) $value, $text);
            }
        }

        return $text;
    }
}
