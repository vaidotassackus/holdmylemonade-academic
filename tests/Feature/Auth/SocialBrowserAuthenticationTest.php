<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\MagicLoginLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SocialBrowserAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('socialBrowsers')]
    public function test_social_browser_magic_link_stays_on_the_web_and_keeps_campaign_attribution(string $userAgent): void
    {
        Notification::fake();
        $this->withHeader('User-Agent', $userAgent);
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->get('/lt?'.http_build_query([
            'utm_source' => 'meta',
            'utm_medium' => 'paid_social',
            'utm_campaign' => 'lt_family_start_01',
            'utm_content' => 'small_win_video',
        ]))->assertOk();
        $this->get('/register?entry=home')->assertOk();
        $this->post('/magic-link/request', ['email' => 'social-parent@example.test'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $user = User::where('email', 'social-parent@example.test')->firstOrFail();
        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });

        $this->assertStringNotContainsString('app=', $magicLink);
        $this->assertStringNotContainsString('app_state=', $magicLink);
        $this->assertFalse(session()->has('magic_link_app_state_hash'));
        $this->assertDatabaseHas('family_campaign_attributions', [
            'family_id' => $user->family_id,
            'campaign_code' => 'lt_family_start_01',
            'variant_code' => 'small_win_video',
        ]);
        $this->get($magicLink)->assertRedirect(route('onboarding'));
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('socialBrowsers')]
    public function test_social_browser_google_login_does_not_enter_the_native_bridge(string $userAgent): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => route('auth.google.callback'),
            'auth.native_oauth.allow_legacy_unbound' => false,
        ]);

        $response = $this->withHeader('User-Agent', $userAgent)->get('/auth/google');

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertStringStartsWith('https://accounts.google.com/', $response->headers->get('Location'));
        $this->assertFalse(session()->has('oauth_app_bridge'));
        $this->assertFalse(session()->has('oauth_app_platform'));
        $this->assertNotEmpty(session('state'));
    }

    #[DataProvider('nativeBrowsers')]
    public function test_our_app_marker_preserves_native_magic_links(string $userAgent, string $platform): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->withHeader('User-Agent', $userAgent)
            ->post('/magic-link/request', ['email' => $user->email])
            ->assertRedirect()->assertSessionHasNoErrors();

        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });
        $this->assertStringContainsString('app='.$platform, $magicLink);
        $this->assertStringContainsString('app_state=', $magicLink);
        $this->get($magicLink)->assertRedirect('/app?hml_source='.$platform.'_app');
        $this->assertAuthenticatedAs($user);
    }

    public static function socialBrowsers(): array
    {
        return [
            'Facebook Android webview' => ['Mozilla/5.0 (Linux; Android 15; Pixel 9 Build/AP3A; wv) AppleWebKit/537.36 Version/4.0 Chrome/130.0.0.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/490.0.0.0]'],
            'Instagram iOS webview' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 350.0.0.0'],
            'Facebook iOS webview' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/490.0.0.0]'],
        ];
    }

    public static function nativeBrowsers(): array
    {
        return [
            'HML Android' => ['Mozilla/5.0 (Linux; Android 15; wv) AppleWebKit/537.36 HoldMyLemonadeApp/android', 'android'],
            'HML iOS' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 HoldMyLemonadeApp/ios', 'ios'],
        ];
    }
}
