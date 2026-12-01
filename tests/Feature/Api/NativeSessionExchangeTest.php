<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The native Android app replaces the old WebView app in place, so the old
 * app's cookies are still on the phone. They are traded for a token once,
 * and the family's analytics switch is reachable from the app.
 */
class NativeSessionExchangeTest extends TestCase
{
    use RefreshDatabase;

    private const ANDROID = ['X-HML-Client' => 'HoldMyLemonadeNative/android'];

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::query()->create(['name' => 'Update Family']);
        $this->parent = User::factory()->create(['role' => 'parent', 'family_id' => $this->family->id]);
        $this->kid = User::factory()->create(['role' => 'kid', 'family_id' => $this->family->id, 'username' => 'update-kid']);
    }

    public function test_a_web_session_from_the_old_app_is_traded_for_a_token_once(): void
    {
        $token = $this->actingAs($this->parent, 'web')
            ->withHeaders(self::ANDROID)
            ->postJson('/api/v1/auth/exchange-session', ['device_id' => 'pixel-1'])
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id)
            ->assertJsonPath('is_new_user', false)
            ->json('token');

        $stored = PersonalAccessToken::findToken($token);
        $this->assertNotNull($stored);
        $this->assertSame('mobile-pixel-1', $stored->name);
        $this->assertSame($this->parent->id, $stored->tokenable_id);

        // The session went with the trade.
        $this->assertGuest('web');
    }

    public function test_a_kid_signed_in_on_the_old_app_stays_that_kid(): void
    {
        $this->actingAs($this->kid, 'web')
            ->withHeaders(self::ANDROID)
            ->postJson('/api/v1/auth/exchange-session')
            ->assertOk()
            ->assertJsonPath('user.id', $this->kid->id);
    }

    public function test_a_phone_switched_to_a_kid_on_the_web_comes_back_as_the_parent(): void
    {
        $this->actingAs($this->kid, 'web')
            ->withSession(['original_parent_id' => $this->parent->id])
            ->withHeaders(self::ANDROID)
            ->postJson('/api/v1/auth/exchange-session')
            ->assertOk()
            ->assertJsonPath('user.id', $this->parent->id);
    }

    public function test_a_parent_id_from_another_family_is_not_trusted(): void
    {
        $stranger = User::factory()->create([
            'role' => 'parent',
            'family_id' => Family::query()->create(['name' => 'Other Family'])->id,
        ]);

        $this->actingAs($this->kid, 'web')
            ->withSession(['original_parent_id' => $stranger->id])
            ->withHeaders(self::ANDROID)
            ->postJson('/api/v1/auth/exchange-session')
            ->assertOk()
            ->assertJsonPath('user.id', $this->kid->id);
    }

    public function test_without_a_session_there_is_nothing_to_trade(): void
    {
        $this->withHeaders(self::ANDROID)
            ->postJson('/api/v1/auth/exchange-session')
            ->assertUnauthorized();
    }

    public function test_only_the_native_android_app_may_trade_a_session(): void
    {
        $this->actingAs($this->parent, 'web')
            ->postJson('/api/v1/auth/exchange-session')
            ->assertForbidden();
        $this->actingAs($this->parent, 'web')
            ->withHeaders(['X-HML-Client' => 'web'])
            ->postJson('/api/v1/auth/exchange-session')
            ->assertForbidden();
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_a_demo_session_gets_no_token(): void
    {
        $this->actingAs($this->parent, 'web')
            ->withSession(['demo_mode' => true])
            ->withHeaders(self::ANDROID)
            ->postJson('/api/v1/auth/exchange-session')
            ->assertForbidden();
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_native_app_is_told_once_when_to_ask_for_a_rating(): void
    {
        Sanctum::actingAs($this->parent);
        $this->getJson('/api/v1/dashboard', self::ANDROID)->assertOk()->assertJsonPath('app_review_prompt', false);

        foreach (range(1, 3) as $number) {
            \App\Models\Goal::query()->create([
                'family_id' => $this->family->id,
                'child_id' => $this->kid->id,
                'created_by' => $this->parent->id,
                'title' => "Goal {$number}",
                'target_lemo' => 5,
                'status' => \App\Models\Goal::STATUS_COMPLETED,
            ]);
        }
        $this->parent->forceFill(['onboarding_completed_at' => now()])->save();
        Sanctum::actingAs($this->parent->fresh());

        $this->getJson('/api/v1/dashboard', self::ANDROID)->assertJsonPath('app_review_prompt', true);
        // Another client of the API (the browser extension) is never told to ask.
        $this->getJson('/api/v1/dashboard')->assertJsonPath('app_review_prompt', false);

        $this->postJson('/api/v1/app-review-prompt/shown')->assertNoContent();
        Sanctum::actingAs($this->parent->fresh());
        $this->getJson('/api/v1/dashboard', self::ANDROID)->assertJsonPath('app_review_prompt', false);

        // A kid is never asked.
        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/dashboard', self::ANDROID)->assertJsonPath('app_review_prompt', false);
    }

    public function test_the_profile_says_whether_the_family_shares_app_analytics_and_a_parent_can_turn_it_off(): void
    {
        Sanctum::actingAs($this->parent);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('family.native_analytics_enabled', true);

        $this->patchJson('/api/v1/family/native-analytics', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('enabled', false);
        // A new request loads the family again; the test's model must too.
        Sanctum::actingAs($this->parent->fresh());
        $this->getJson('/api/v1/me')->assertJsonPath('family.native_analytics_enabled', false);

        // The kid's devices follow the family's choice.
        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/me')->assertJsonPath('family.native_analytics_enabled', false);
        $this->patchJson('/api/v1/family/native-analytics', ['enabled' => true])->assertForbidden();
    }
}
