<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The goal and reward idea catalogs the web keeps in
 * `resources/js/data/*Suggestions.{locale}.json`, served to the native app
 * in the request's language (ApiLocale picks it from Accept-Language).
 */
class IdeasController extends Controller
{
    private const LOCALES = ['en', 'lt', 'de'];

    public function goals(): JsonResponse
    {
        return $this->catalog('goalSuggestions', 'target_lemo');
    }

    public function awards(): JsonResponse
    {
        return $this->catalog('awardSuggestions', 'price_lemo');
    }

    private function catalog(string $file, string $amountKey): JsonResponse
    {
        $locale = app()->getLocale();
        if (! in_array($locale, self::LOCALES, true)) {
            $locale = 'en';
        }

        $decoded = json_decode((string) file_get_contents(resource_path("js/data/{$file}.{$locale}.json")), true);

        $categories = collect($decoded['categories'] ?? [])
            ->map(fn (array $category) => [
                'id' => (string) ($category['id'] ?? ''),
                'label' => (string) ($category['label'] ?? ''),
                'ideas' => collect($category['suggestions'] ?? [])
                    ->map(fn (array $idea) => [
                        'title' => $this->withoutDashes((string) ($idea['title'] ?? '')),
                        'description' => isset($idea['description']) ? $this->withoutDashes((string) $idea['description']) : null,
                        'lemo' => (int) ($idea[$amountKey] ?? 0),
                    ])
                    ->filter(fn (array $idea) => $idea['title'] !== '' && $idea['lemo'] > 0)
                    ->values(),
            ])
            ->filter(fn (array $category) => $category['ideas']->isNotEmpty())
            ->values();

        return response()->json([
            'locale' => $locale,
            'categories' => $categories,
        ]);
    }

    /**
     * The catalogs put long dashes and double hyphens between clauses; the
     * app's copy uses neither, so they become commas.
     */
    private function withoutDashes(string $text): string
    {
        return trim((string) preg_replace('/\s*(?:\x{2014}|\x{2013}|--)\s*/u', ', ', $text));
    }
}
