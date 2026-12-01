<?php

namespace Tests\Unit;

use App\Support\AnalyticsPathSanitizer;
use PHPUnit\Framework\TestCase;

class AnalyticsPathSanitizerTest extends TestCase
{
    public function test_it_replaces_sensitive_route_segments_and_drops_auth_query_values(): void
    {
        $this->assertSame(
            '/reset-password/:token?utm_source=email',
            AnalyticsPathSanitizer::sanitize('/reset-password/secret-token?email=user%40example.com&utm_source=email'),
        );

        $this->assertSame(
            'https://holdmylemonade.com/verify-email/:id/:hash',
            AnalyticsPathSanitizer::sanitize(
                'https://holdmylemonade.com/verify-email/42/private-hash?expires=123&signature=secret',
            ),
        );

        $this->assertSame(
            '/magic-link/consume?hml_source=ios_app',
            AnalyticsPathSanitizer::sanitize(
                '/magic-link/consume?token=secret&oobCode=private&accessToken=hidden&email=user%40example.com&signature=signed&hml_source=ios_app',
            ),
        );
    }

    public function test_it_preserves_safe_product_attribution_parameters(): void
    {
        $this->assertSame(
            '/register?entry=article_routine&category=chores&utm_source=google',
            AnalyticsPathSanitizer::sanitize(
                '/register?entry=article_routine&category=chores&utm_source=google&ref=family-code',
            ),
        );
    }
}
