<?php

namespace Tests\Unit;

use App\Http\Middleware\LogOAuthFlow;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class LogOAuthFlowTest extends TestCase
{
    public function test_oauth_diagnostics_only_include_allowlisted_metadata(): void
    {
        $request = Request::create('/auth/google?code=secret-code&token=secret-token', 'GET', [
            'app' => 'ios',
            'app_state' => 'secret-state',
            'app_challenge' => 'secret-challenge',
        ]);
        $request->setRouteResolver(fn () => (new Route('GET', 'auth/google', fn () => null))->name('auth.google'));
        Log::shouldReceive('info')->once()->with('oauth.flow', [
            'route' => 'auth.google',
            'status' => 302,
            'destination' => 'https_bridge',
            'platform' => 'ios',
            'has_app_state' => true,
            'has_app_challenge' => true,
            'has_app_verifier' => false,
        ]);
        $response = redirect('/auth/webview/bridge?token=secret-transfer-token');

        $this->assertSame($response, (new LogOAuthFlow)->handle($request, fn () => $response));
    }

    public function test_unrelated_requests_are_not_logged(): void
    {
        Log::shouldReceive('info')->never();
        $request = Request::create('/login');
        $response = response('login');

        $this->assertSame($response, (new LogOAuthFlow)->handle($request, fn () => $response));
    }

    public function test_logging_failure_does_not_interrupt_the_callback(): void
    {
        $request = Request::create('/auth/google/callback');
        $request->setRouteResolver(fn () => (new Route('GET', 'auth/google/callback', fn () => null))->name('auth.google.callback'));
        Log::shouldReceive('info')->once()->andThrow(new \RuntimeException('unavailable'));
        $response = redirect()->away('holdmylemonade://oauth-complete');

        $this->assertSame($response, (new LogOAuthFlow)->handle($request, fn () => $response));
    }
}
