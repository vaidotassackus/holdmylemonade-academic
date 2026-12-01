<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\MagicLoginLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MetaCampaignAttributionTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('campaignPages')]
    public function test_campaign_links_keep_locale_without_marketing_parameters(string $locale, string $path): void
    {
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Marketing/MetaCampaign')
            ->where('campaign.locale', $locale)
            ->where('campaign.registerUrl', '/register?locale='.$locale)
            ->where('campaign.demoUrl', '/demo/start/parent?locale='.$locale));
    }

    #[DataProvider('campaignLinks')]
    public function test_internal_campaign_click_preserves_both_original_touches(string $locale, string $path, string $link): void
    {
        $this->get('/meta/morning-routine?utm_source=newsletter&utm_medium=email&utm_campaign=first_campaign&utm_content=first_variant&fbclid=first-click')
            ->assertOk();

        $firstTouch = session('marketing_attribution.first_touch');
        $landing = $this->get($path.'?'.http_build_query([
            'utm_source' => 'meta',
            'utm_medium' => 'paid_social',
            'utm_campaign' => 'lt_stop_nagging_v1',
            'utm_content' => 'creative_b',
            'fbclid' => 'latest-click',
            'hml_campaign' => 'family_experiment',
            'hml_angle' => 'stop_nagging',
        ]))->assertOk();

        $originalAttribution = session('marketing_attribution');
        $this->assertSame($firstTouch, $originalAttribution['first_touch']);
        $this->assertSame('creative_b', data_get($originalAttribution, 'latest_touch.query.utm_content'));
        $this->assertStringEndsWith('.latest-click', data_get($originalAttribution, 'latest_touch.fbc'));

        $this->openCampaignLink($landing->inertiaProps('campaign.'.$link), $link);

        $this->assertSame($originalAttribution, session('marketing_attribution'));
        $this->assertSame($locale, session('locale'));
    }

    #[DataProvider('campaignLinks')]
    public function test_untagged_campaign_click_does_not_create_paid_meta_attribution(string $locale, string $path, string $link): void
    {
        $landing = $this->get($path)->assertOk()->assertSessionMissing('marketing_attribution');

        $this->openCampaignLink($landing->inertiaProps('campaign.'.$link), $link);

        $this->assertNull(session('marketing_attribution'));
        $this->assertSame($locale, session('locale'));
    }

    public function test_same_browser_magic_link_registration_preserves_attribution_without_a_url_angle(): void
    {
        Notification::fake();

        $landing = $this->get('/lt/meta/maziau-kartojimo?utm_source=meta&utm_medium=paid_social&utm_campaign=week1&utm_content=creative_a&fbclid=registration-click')
            ->assertOk();
        $originalAttribution = session('marketing_attribution');

        $this->get($landing->inertiaProps('campaign.registerUrl'))->assertOk();
        $this->post('/magic-link/request', ['email' => 'campaign-parent@example.com'])
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'campaign-parent@example.com')->firstOrFail();
        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });

        $this->get($magicLink)->assertRedirect(route('onboarding'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('onboarding'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Onboarding/Index')
            ->where('justRegistered', 'magic_link'));
        $this->assertSame($originalAttribution, session('marketing_attribution'));
        $this->assertSame('lt', session('locale'));
    }

    private function openCampaignLink(string $url, string $link): void
    {
        if ($link === 'demoUrl') {
            User::factory()->create([
                'email' => 'demo-parent@holdmylemonade.com',
                'role' => 'parent',
            ]);
            $this->get($url)->assertRedirect('/app');

            return;
        }

        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Register'));
    }

    public static function campaignPages(): array
    {
        $locales = [
            'en' => ['stop-nagging', 'morning-routine', 'lemo-rewards', 'money-skills'],
            'lt' => ['maziau-kartojimo', 'ryto-rutina', 'lemo-atlygiai', 'finansinis-ugdymas'],
            'de' => ['weniger-erinnern', 'morgenroutine', 'lemo-belohnungen', 'geldkompetenz'],
        ];
        $cases = [];
        foreach ($locales as $locale => $slugs) {
            foreach ($slugs as $slug) {
                $cases[$locale.' '.$slug] = [$locale, ($locale === 'en' ? '' : '/'.$locale).'/meta/'.$slug];
            }
        }

        return $cases;
    }

    public static function campaignLinks(): array
    {
        $cases = [];
        foreach (['en' => '/meta/stop-nagging', 'lt' => '/lt/meta/maziau-kartojimo', 'de' => '/de/meta/weniger-erinnern'] as $locale => $path) {
            foreach (['registerUrl', 'demoUrl'] as $link) {
                $cases[$locale.' '.$link] = [$locale, $path, $link];
            }
        }

        return $cases;
    }
}
