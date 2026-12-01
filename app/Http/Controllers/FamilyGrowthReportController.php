<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FamilyGrowthReportController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $timezone = (string) config('growth.timezone', 'Europe/Vilnius');
        $today = CarbonImmutable::now($timezone)->toDateString();
        $validated = $request->validate([
            'as_of' => ['nullable', 'string', 'date_format:Y-m-d', 'before_or_equal:'.$today, 'after_or_equal:2020-01-01'],
            'segment' => ['nullable', 'string', Rule::in(['real', 'external', 'owner', 'demo', 'test', 'all'])],
            'format' => ['nullable', 'string', Rule::in(['json'])],
        ]);
        $query = http_build_query(array_filter($validated, fn ($value) => $value !== null && $value !== ''), '', '&', PHP_QUERY_RFC3986);
        $url = 'https://admin.holdmylemonade.com/growth'.($query !== '' ? '?'.$query : '');

        // The existing admin app owns authentication and report rendering.
        return redirect()->away($url, 302, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
