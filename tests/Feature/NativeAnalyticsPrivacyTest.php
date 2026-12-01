<?php

namespace Tests\Feature;

use Tests\TestCase;

class NativeAnalyticsPrivacyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'production');
        config()->set('services.ga.measurement_id', 'G-TEST123');
        config()->set('services.meta.pixel_id', 'META-TEST123');
    }

    public function test_native_source_requests_do_not_render_google_analytics_or_ads_tags(): void
    {
        foreach (['native_app', 'ios_app', 'android_app'] as $source) {
            $this->get('/?hml_source='.$source)
                ->assertOk()
                ->assertDontSee('googletagmanager.com', false)
                ->assertDontSee('connect.facebook.net', false)
                ->assertDontSee('AW-17927605550', false)
                ->assertDontSee('G-TEST123', false)
                ->assertDontSee('META-TEST123', false);
        }
    }

    public function test_native_app_user_agents_do_not_render_google_analytics_or_ads_tags(): void
    {
        foreach (['ios', 'android'] as $platform) {
            $this->withHeader('User-Agent', 'HoldMyLemonadeApp/'.$platform)
                ->get('/')
                ->assertOk()
                ->assertDontSee('googletagmanager.com', false)
                ->assertDontSee('connect.facebook.net', false)
                ->assertDontSee('AW-17927605550', false)
                ->assertDontSee('G-TEST123', false)
                ->assertDontSee('META-TEST123', false);
        }
    }

    public function test_regular_website_requests_keep_existing_google_tags(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('googletagmanager.com', false)
            ->assertSee('connect.facebook.net', false)
            ->assertSee('AW-17927605550', false)
            ->assertSee('G-TEST123', false)
            ->assertSee('META-TEST123', false);
    }

    public function test_third_party_embedded_browsers_remain_regular_web_requests(): void
    {
        $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 [FBAN/FBIOS]'
        )
            ->get('/')
            ->assertOk()
            ->assertSee('googletagmanager.com', false)
            ->assertSee('connect.facebook.net', false)
            ->assertSee('AW-17927605550', false)
            ->assertSee('G-TEST123', false)
            ->assertSee('META-TEST123', false);
    }
}
