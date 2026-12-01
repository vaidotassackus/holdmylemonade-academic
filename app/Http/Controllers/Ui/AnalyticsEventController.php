<?php

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Services\MetaConversionsApiService;
use App\Support\AnalyticsPathSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AnalyticsEventController extends Controller
{
    public function store(Request $request, MetaConversionsApiService $metaConversions)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'params' => ['nullable', 'array'],
            'meta_event_id' => ['nullable', 'string', 'max:120'],
        ]);

        $params = collect($validated['params'] ?? [])
            ->map(function ($value, $key) {
                if (is_bool($value) || is_int($value) || is_float($value)) {
                    return $value;
                }

                if (is_string($value)) {
                    $sanitized = AnalyticsPathSanitizer::shouldSanitizeParameter((string) $key)
                        ? AnalyticsPathSanitizer::sanitize($value)
                        : $value;

                    return mb_substr($sanitized, 0, 250);
                }

                return null;
            })
            ->filter(fn ($value) => $value !== null)
            ->all();

        $user = $request->user();

        Log::channel('analytics')->info('analytics.client_event', [
            'name' => $validated['name'],
            'params' => $params,
            'user_id' => $user?->id,
            'family_id' => $user?->family_id,
            'path' => $request->path(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        $metaConversions->sendClientEvent(
            $request,
            $validated['name'],
            $params,
            $validated['meta_event_id'] ?? null,
        );

        return response()->noContent();
    }
}
