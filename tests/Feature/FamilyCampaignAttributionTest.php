<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\MagicLoginLinkNotification;
use App\Services\FamilyCampaignAttributionRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class FamilyCampaignAttributionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->freezeTime();
    }

    #[DataProvider('registrationVariants')]
    public function test_new_families_keep_only_reviewed_campaign_codes(string $method, string $variant): void
    {
        // First-time visitors can accept the banner after arriving on the ad URL.
        $this->land(['utm_content' => $variant, 'fbclid' => 'private-click', 'utm_term' => 'private-text']);
        $touches = session('marketing_attribution');
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->get('/register?locale=lt')->assertOk();
        $user = $this->register($method);

        $this->assertDatabaseCount('family_campaign_attributions', 1);
        $this->assertEquals([
            'family_id' => $user->family_id,
            'campaign_code' => 'lt_family_start_01',
            'variant_code' => $variant,
            'attribution_rule' => FamilyCampaignAttributionRecorder::RULE,
            'touched_at' => now('UTC')->toDateTimeString(),
            'created_at' => now('UTC')->toDateTimeString(),
        ], (array) DB::table('family_campaign_attributions')->first());
        $this->assertSame($touches, session('marketing_attribution'));
        $this->assertArrayNotHasKey('campaign_code', Family::findOrFail($user->family_id)->toArray());

        if ($method === 'magic_link') {
            $link = null;
            Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$link) {
                $link = $notification->magicLink;

                return true;
            });
            $this->get($link)->assertRedirect(route('onboarding'));
            $this->assertAuthenticatedAs($user);
            $this->assertDatabaseCount('family_campaign_attributions', 1);
        }

        // The association survives the browser session and follows family deletion.
        $this->flushSession();
        $this->assertDatabaseHas('family_campaign_attributions', ['family_id' => $user->family_id]);
        Family::findOrFail($user->family_id)->delete();
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    #[DataProvider('unconsentedRegistrations')]
    public function test_registration_requires_current_cookie_consent(string $method, ?string $consent): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        $this->withUnencryptedCookie('hml_meta_consent', $consent ?? '');
        $this->register($method, ['hml_meta_consent' => 'accepted']);
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    #[DataProvider('unknownTouches')]
    public function test_latest_unrecognized_touch_never_falls_back_to_an_earlier_paid_touch(array $query): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        $this->get('/lt?'.http_build_query($query))->assertOk();
        $this->register('magic_link');
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    public function test_latest_known_variant_wins_without_rewriting_first_touch(): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        $this->travel(1)->hours();
        $this->land(['utm_content' => 'visible_effort']);
        $this->register('email');

        $this->assertDatabaseHas('family_campaign_attributions', [
            'variant_code' => 'visible_effort',
            'touched_at' => now('UTC')->toDateTimeString(),
        ]);
        $this->assertSame('clear_agreement', session('marketing_attribution.first_touch.query.utm_content'));
    }

    #[DataProvider('missingSessions')]
    public function test_untagged_or_different_browser_registrations_remain_unknown(bool $previousSession): void
    {
        if ($previousSession) {
            $this->land();
            $this->flushSession();
        }
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->get('/lt')->assertOk();
        $this->register('magic_link');
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    public function test_magic_link_retries_do_not_change_original_registration_attribution(): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        $user = $this->register('magic_link');
        $original = DB::table('family_campaign_attributions')->first();
        $this->travel(2)->minutes();
        $this->land(['utm_content' => 'visible_effort']);
        $this->register('magic_link');

        $this->assertDatabaseCount('family_campaign_attributions', 1);
        $this->assertEquals($original, DB::table('family_campaign_attributions')->first());

        // Linking Google to this same account also leaves the original row intact.
        $this->register('google');
        $this->assertDatabaseCount('family_campaign_attributions', 1);
        $this->assertEquals($original, DB::table('family_campaign_attributions')->first());
        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('existingAccountMethods')]
    public function test_existing_families_and_children_are_never_backfilled(string $method, string $role): void
    {
        $family = Family::create(['name' => 'Existing family']);
        User::factory()->create(['email' => 'campaign-parent@example.com', 'role' => $role, 'family_id' => $family->id]);
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        $this->register($method);
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    #[DataProvider('nativeRequests')]
    public function test_native_registration_is_not_assigned_to_the_web_campaign(array $headers, array $input, array $session): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        $this->withHeaders($headers)->withSession($session);
        $this->register('magic_link', $input);
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    public function test_google_native_callback_in_external_browser_is_excluded(): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        config(['auth.native_oauth.allow_legacy_unbound' => true]);
        $this->withSession(['oauth_app_bridge' => true, 'oauth_app_platform' => 'android']);
        $this->register('google');
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    public function test_native_source_on_registration_request_is_excluded(): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        $this->post('/magic-link/request?hml_source=ios_app', ['email' => 'campaign-parent@example.com'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'campaign-parent@example.com']);
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    public function test_registration_still_works_before_the_deployment_migration_runs(): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        \Illuminate\Support\Facades\Schema::drop('family_campaign_attributions');
        $user = $this->register('magic_link');
        $this->assertDatabaseHas('families', ['id' => $user->family_id]);
    }

    #[DataProvider('touchAges')]
    public function test_attribution_has_a_bounded_thirty_day_window(int $ageSeconds, int $expectedCount): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        $this->travel($ageSeconds)->seconds();
        $this->register('magic_link');
        $this->assertDatabaseCount('family_campaign_attributions', $expectedCount);
    }

    public function test_failed_registration_rolls_back_the_campaign_association(): void
    {
        $this->withUnencryptedCookie('hml_meta_consent', 'accepted');
        $this->land();
        FamilyMember::creating(function () {
            $this->assertDatabaseCount('family_campaign_attributions', 1);
            throw new RuntimeException('Simulated registration failure');
        });
        $this->withoutExceptionHandling();

        try {
            $this->register('email');
            $this->fail('Expected registration to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated registration failure', $exception->getMessage());
        }

        $this->assertDatabaseCount('families', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('family_campaign_attributions', 0);
    }

    private function land(array $overrides = []): void
    {
        $this->get('/lt?'.http_build_query(array_replace(self::campaignQuery(), $overrides)))->assertOk();
    }

    private function register(string $method, array $input = []): User
    {
        $email = 'campaign-parent@example.com';
        if ($method === 'google') {
            $googleUser = (new GoogleUser)->map(['id' => 'campaign-google-id', 'email' => $email, 'name' => 'Campaign parent']);
            Socialite::shouldReceive('driver->user')->once()->andReturn($googleUser);
            $response = $this->get('/auth/google/callback?'.http_build_query(['code' => 'test-code'] + $input));
        } elseif ($method === 'email') {
            $response = $this->post('/register', $input + [
                'name' => 'Campaign parent', 'email' => $email,
                'password' => 'password', 'password_confirmation' => 'password',
                'role_in_family' => 'mother',
            ]);
        } else {
            $response = $this->post('/magic-link/request', $input + ['email' => $email]);
        }

        $response->assertRedirect()->assertSessionHasNoErrors();

        return User::where('email', $email)->firstOrFail();
    }

    private static function campaignQuery(): array
    {
        return ['utm_source' => 'meta', 'utm_medium' => 'paid_social', 'utm_campaign' => 'lt_family_start_01', 'utm_content' => 'clear_agreement'];
    }

    public static function registrationVariants(): array
    {
        $cases = [];
        foreach (['email', 'magic_link', 'google'] as $method) {
            foreach (['clear_agreement', 'visible_effort', 'small_win_video'] as $variant) {
                $cases[$method.' '.$variant] = [$method, $variant];
            }
        }

        return $cases;
    }

    public static function unconsentedRegistrations(): array
    {
        $cases = [];
        foreach (['email', 'magic_link', 'google'] as $method) {
            foreach ([null, 'rejected', 'invalid'] as $consent) {
                $cases[$method.' '.($consent ?? 'missing')] = [$method, $consent];
            }
        }

        return $cases;
    }

    public static function unknownTouches(): array
    {
        $cases = [
            'only click ID' => [['fbclid' => 'unknown-click']],
            'legacy campaign angle' => [['hml_campaign' => 'lt_family_start_01', 'hml_angle' => 'clear_agreement']],
        ];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $key) {
            foreach (['unknown', '', ['invalid-array']] as $value) {
                $cases[$key.' '.json_encode($value)] = [array_replace(self::campaignQuery(), [$key => $value])];
            }
        }

        return $cases;
    }

    public static function missingSessions(): array
    {
        return ['untagged visitor' => [false], 'lost session' => [true]];
    }

    public static function existingAccountMethods(): array
    {
        return [['magic_link', 'parent'], ['magic_link', 'kid'], ['google', 'parent'], ['google', 'kid']];
    }

    public static function nativeRequests(): array
    {
        return [
            'iOS user agent' => [['User-Agent' => 'HoldMyLemonadeApp/ios'], [], []],
            'Android user agent' => [['User-Agent' => 'HoldMyLemonadeApp/android'], [], []],
            'app header' => [['X-HML-Client' => 'app'], [], []],
            'device token' => [['X-Device-Token' => 'test-device'], [], []],
            'native magic link' => [[], ['app' => 'ios'], []],
            'native session' => [[], [], ['oauth_app_bridge' => true]],
        ];
    }

    public static function touchAges(): array
    {
        return ['30 days inclusive' => [30 * 86400, 1], 'expired' => [30 * 86400 + 1, 0], 'future' => [-1, 0]];
    }
}
