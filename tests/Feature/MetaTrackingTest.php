<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MetaTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_landing_page_renders_with_campaign_props_and_captures_attribution(): void
    {
        $this->get('/lt/meta/maziau-kartojimo?utm_source=meta&utm_medium=paid_social&utm_campaign=week1&fbclid=fb-click-123')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marketing/MetaCampaign')
                ->where('campaign.id', 'stop-nagging')
                ->where('campaign.angle', 'stop_nagging')
                ->where('seo.locale', 'lt'));

        $attribution = session('marketing_attribution');

        $this->assertSame('meta', data_get($attribution, 'first_touch.query.utm_source'));
        $this->assertSame('paid_social', data_get($attribution, 'first_touch.query.utm_medium'));
        $this->assertSame('week1', data_get($attribution, 'first_touch.query.utm_campaign'));
        $this->assertSame('fb-click-123', data_get($attribution, 'first_touch.query.fbclid'));
        $this->assertStringStartsWith('fb.1.', data_get($attribution, 'first_touch.fbc'));
    }

    public function test_marketing_attribution_keeps_first_touch_and_updates_latest_touch(): void
    {
        $this->get('/lt/meta/maziau-kartojimo?utm_source=meta&utm_campaign=first&fbclid=first-click')
            ->assertOk();

        $this->get('/lt/meta/ryto-rutina?utm_source=meta&utm_campaign=latest&fbclid=latest-click')
            ->assertOk();

        $attribution = session('marketing_attribution');

        $this->assertSame('first', data_get($attribution, 'first_touch.query.utm_campaign'));
        $this->assertSame('latest', data_get($attribution, 'latest_touch.query.utm_campaign'));
        $this->assertSame('/lt/meta/maziau-kartojimo', data_get($attribution, 'first_touch.landing_path'));
        $this->assertSame('/lt/meta/ryto-rutina', data_get($attribution, 'latest_touch.landing_path'));
    }

    public function test_meta_pixel_script_renders_only_for_regular_production_web_requests(): void
    {
        $this->app->instance('env', 'production');
        config()->set('services.meta.pixel_id', '1234567890');

        $this->get('/')
            ->assertOk()
            ->assertSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertSee("window.fbq('set', 'autoConfig', false, pixelId);", false)
            ->assertSee('1234567890', false);

        $this->get('/?hml_source=native_app')
            ->assertOk()
            ->assertDontSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertDontSee('1234567890', false);

        $kid = User::factory()->create([
            'role' => 'kid',
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($kid)
            ->get('/goals')
            ->assertOk()
            ->assertDontSee('connect.facebook.net/en_US/fbevents.js', false)
            ->assertDontSee('1234567890', false);
    }

    public function test_meta_capi_sends_mapped_events_when_marketing_consent_exists(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['events_received' => 1], 200),
        ]);

        config()->set('services.meta.dataset_id', 'dataset-123');
        config()->set('services.meta.access_token', 'token-123');
        config()->set('services.meta.test_event_code', 'TEST123');
        config()->set('services.meta.graph_version', 'v25.0');

        $this->actingAs(User::factory()->create([
            'role' => 'parent',
            'onboarding_completed_at' => null,
            'onboarding_skipped_at' => null,
        ]))
            ->withUnencryptedCookie('hml_meta_consent', 'accepted')
            ->withUnencryptedCookie('_fbp', 'fb.1.111.222')
            ->withSession([
                'marketing_attribution' => [
                    'first_touch' => [
                        'landing_path' => '/lt/meta/maziau-kartojimo',
                        'query' => ['utm_campaign' => 'first', 'fbclid' => 'first-click'],
                        'fbc' => 'fb.1.111.first-click',
                    ],
                    'latest_touch' => [
                        'landing_path' => '/lt/meta/ryto-rutina',
                        'query' => ['utm_campaign' => 'latest', 'fbclid' => 'latest-click'],
                        'fbc' => 'fb.1.222.latest-click',
                    ],
                ],
            ])
            ->post('/analytics/events', [
                'name' => 'sign_up',
                'meta_event_id' => 'hml_sign_up_test',
                'params' => [
                    'path' => 'https://holdmylemonade.com/lt/meta/maziau-kartojimo?utm_campaign=first',
                    'method' => 'magic_link',
                    'journey_source' => 'direct',
                    'child_name_length' => 5,
                    'family_id' => 99,
                ],
            ])
            ->assertNoContent();

        Http::assertSent(function ($request) {
            $payload = $request->data();

            return $request->url() === 'https://graph.facebook.com/v25.0/dataset-123/events'
                && data_get($payload, 'data.0.event_name') === 'CompleteRegistration'
                && data_get($payload, 'data.0.event_id') === 'hml_sign_up_test'
                && data_get($payload, 'data.0.user_data.fbp') === 'fb.1.111.222'
                && data_get($payload, 'data.0.user_data.fbc') === 'fb.1.222.latest-click'
                && data_get($payload, 'data.0.custom_data.latest_utm_campaign') === 'latest'
                && ! array_key_exists('family_id', data_get($payload, 'data.0.custom_data', []))
                && data_get($payload, 'test_event_code') === 'TEST123';
        });
    }

    public function test_meta_capi_does_not_send_without_consent_or_for_native_requests(): void
    {
        Http::fake();

        config()->set('services.meta.dataset_id', 'dataset-123');
        config()->set('services.meta.access_token', 'token-123');

        $user = User::factory()->create([
            'role' => 'parent',
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($user)->post('/analytics/events', [
            'name' => 'sign_up',
            'params' => ['path' => 'https://holdmylemonade.com/register'],
        ])->assertNoContent();

        $this->actingAs($user)
            ->withUnencryptedCookie('hml_meta_consent', 'accepted')
            ->withHeader('User-Agent', 'HoldMyLemonadeApp/ios')
            ->post('/analytics/events', [
                'name' => 'sign_up',
                'params' => ['path' => 'https://holdmylemonade.com/register'],
            ])->assertNoContent();

        $kid = User::factory()->create([
            'role' => 'kid',
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($kid)
            ->withUnencryptedCookie('hml_meta_consent', 'accepted')
            ->post('/analytics/events', [
                'name' => 'goal_created',
                'params' => ['path' => 'https://holdmylemonade.com/goals'],
            ])->assertNoContent();

        Http::assertNothingSent();
    }
}
