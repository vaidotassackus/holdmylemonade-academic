<?php

return [
    'slow_query_log' => env('DB_SLOW_QUERY_LOG'),
    'slow_query_ms' => (int) env('DB_SLOW_QUERY_MS', 150),
    'slow_query_sample' => (float) env('DB_SLOW_QUERY_SAMPLE', 1.0),
    'slow_query_channel' => env('DB_SLOW_QUERY_CHANNEL', 'slow_queries'),
    'dashboard_summary_cache_seconds' => (int) env('DASHBOARD_SUMMARY_CACHE_SECONDS', 60),
    'cache_store' => env('PERFORMANCE_CACHE_STORE'),
    'request_metrics' => (bool) env('PERFORMANCE_REQUEST_METRICS', false),
    'slow_request_ms' => (int) env('PERFORMANCE_SLOW_REQUEST_MS', 1000),
    'request_sample' => (float) env('PERFORMANCE_REQUEST_SAMPLE', 0.05),
];
