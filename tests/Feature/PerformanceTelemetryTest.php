<?php

namespace Tests\Feature;

use App\Http\Middleware\MeasureRequestPerformance;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PerformanceTelemetryTest extends TestCase
{
    public function test_slow_requests_record_timings_without_urls_or_account_details(): void
    {
        config(['performance.request_metrics' => true, 'performance.slow_request_ms' => 0]);
        $request = Request::create('/private/123?token=secret');
        $request->setRouteResolver(fn () => (new Route('GET', 'private/{id}', fn () => null))->name('private.show'));
        $request->attributes->set('performance.queries', 3);
        $request->attributes->set('performance.db_ms', 4.2);
        Log::shouldReceive('channel')->once()->with('performance')->andReturnSelf();
        Log::shouldReceive('info')->once()->withArgs(function ($message, $context) {
            $this->assertSame('http.performance', $message);
            $this->assertSame('private.show', $context['route_name']);
            $this->assertSame(3, $context['db_queries']);
            $this->assertSame(4.2, $context['db_ms']);
            $this->assertSame(['route_name', 'method', 'status', 'duration_ms', 'db_queries', 'db_ms'], array_keys($context));

            return true;
        });

        $response = app(MeasureRequestPerformance::class)->handle($request, fn () => response('OK'));
        $this->assertStringStartsWith('app;dur=', $response->headers->get('Server-Timing'));
    }
}
