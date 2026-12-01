<?php

namespace App\Providers;

use App\Models\Goal;
use App\Observers\GoalObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('contact', function (Request $request): array {
            $response = function (Request $request, array $headers) {
                $message = __('app.contact_rate_limited');

                return $request->expectsJson()
                    ? response()->json(['message' => $message], 429, $headers)
                    : back()->withErrors(['message' => $message])->withHeaders($headers);
            };

            return [
                Limit::perHour(5)->by('ip:'.$request->ip())->response($response),
                Limit::perHour(60)->by('global')->response($response),
            ];
        });

        Inertia::share('locale', function () {
            return app()->getLocale();
        });

        // Register Goal observer for streak tracking
        Goal::observe(GoalObserver::class);

        foreach ([\App\Models\Family::class, \App\Models\User::class, Goal::class, \App\Models\Award::class, \App\Models\AwardRedemption::class] as $model) {
            $model::observe(\App\Observers\FamilyGrowthObserver::class);
        }

        foreach ([
            \App\Models\Family::class, \App\Models\User::class, Goal::class,
            \App\Models\Award::class, \App\Models\AwardRedemption::class,
            \App\Models\AwardSuggestion::class, \App\Models\AwardSavingGoal::class,
            \App\Models\WalletTransaction::class, \App\Models\PremiumSubscription::class,
            \App\Models\ProductMomentImpression::class,
        ] as $model) {
            $model::observe(\App\Observers\DashboardCacheObserver::class);
        }

        if (config('performance.request_metrics')) {
            DB::listen(function (QueryExecuted $query): void {
                $request = request();
                $request->attributes->set('performance.queries', $request->attributes->get('performance.queries', 0) + 1);
                $request->attributes->set('performance.db_ms', $request->attributes->get('performance.db_ms', 0) + $query->time);
            });
        }

        $this->registerSlowQueryLogging();
    }

    private function registerSlowQueryLogging(): void
    {
        $enabled = $this->resolveSlowQueryLoggingEnabled();
        if (! $enabled) {
            return;
        }

        $thresholdMs = max(1, (int) config('performance.slow_query_ms', 150));
        $sampleRate = (float) config('performance.slow_query_sample', 1.0);
        $sampleRate = max(0.0, min(1.0, $sampleRate));
        $channel = (string) config('performance.slow_query_channel', 'slow_queries');

        DB::listen(function (QueryExecuted $query) use ($thresholdMs, $sampleRate, $channel): void {
            if ($query->time < $thresholdMs) {
                return;
            }

            if ($sampleRate < 1.0 && mt_rand() / mt_getrandmax() > $sampleRate) {
                return;
            }

            $request = app()->bound('request') ? request() : null;
            $route = $request?->route();

            $context = [
                'time_ms' => round($query->time, 2),
                'threshold_ms' => $thresholdMs,
                'connection' => $query->connectionName,
                'sql' => $this->normalizeSql($query->sql),
                'bindings_count' => count($query->bindings),
                'route_name' => $route?->getName(),
                'method' => $request?->method(),
                'path' => $request?->path(),
                'user_id' => $request?->user()?->id,
            ];

            try {
                Log::channel($channel)->warning('db.slow_query', $context);
            } catch (\Throwable $e) {
                Log::warning('db.slow_query', $context + ['channel_fallback' => true]);
            }
        });
    }

    private function resolveSlowQueryLoggingEnabled(): bool
    {
        $envValue = config('performance.slow_query_log');
        if ($envValue === null || $envValue === '') {
            return app()->environment(['local', 'testing']);
        }

        return filter_var($envValue, FILTER_VALIDATE_BOOLEAN);
    }

    private function normalizeSql(string $sql): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $sql));
    }
}
