<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserDeviceToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MobileAppPromoTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_user_without_a_registered_device_is_offered_the_mobile_apps(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('showMobileAppPromo', true));
    }

    public function test_promo_is_not_offered_before_onboarding_is_finished(): void
    {
        $user = User::factory()->create([
            'role' => 'parent',
            'onboarding_completed_at' => null,
            'onboarding_skipped_at' => null,
        ]);

        $this->actingAs($user)
            ->get('/onboarding')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Index')
                ->where('showMobileAppPromo', false));
    }

    public function test_promo_is_not_offered_after_it_has_already_been_shown(): void
    {
        $user = $this->onboardedUser([
            'mobile_app_promo_shown_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/app')
            ->assertInertia(fn (Assert $page) => $page
                ->where('showMobileAppPromo', false));
    }

    public function test_promo_is_not_offered_when_user_has_a_registered_mobile_device(): void
    {
        $user = $this->onboardedUser();

        UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'token' => 'registered-mobile-token',
            'platform' => 'ios',
        ]);

        $this->actingAs($user)
            ->get('/app')
            ->assertInertia(fn (Assert $page) => $page
                ->where('showMobileAppPromo', false));
    }

    public function test_promo_is_not_offered_inside_the_native_app(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->get('/app?hml_source=ios_app')
            ->assertInertia(fn (Assert $page) => $page
                ->where('showMobileAppPromo', false));

        $this->actingAs($user)
            ->withHeader('User-Agent', 'HoldMyLemonadeApp/android')
            ->get('/app')
            ->assertInertia(fn (Assert $page) => $page
                ->where('showMobileAppPromo', false));
    }

    public function test_promo_is_not_offered_while_parent_is_viewing_a_child_profile(): void
    {
        $parent = $this->onboardedUser();
        $kid = $this->onboardedUser(['role' => 'kid']);

        $this->actingAs($kid)
            ->withSession(['original_parent_id' => $parent->id])
            ->get('/app')
            ->assertInertia(fn (Assert $page) => $page
                ->where('showMobileAppPromo', false));
    }

    public function test_promo_is_not_offered_in_demo_mode(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->withSession(['demo_mode' => true])
            ->get('/app')
            ->assertInertia(fn (Assert $page) => $page
                ->where('showMobileAppPromo', false));
    }

    public function test_marking_promo_as_shown_is_persisted_and_idempotent(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->post('/mobile-app-promo/shown')
            ->assertNoContent();

        $firstShownAt = $user->fresh()->mobile_app_promo_shown_at;
        $this->assertNotNull($firstShownAt);

        $this->travel(5)->minutes();

        $this->actingAs($user)
            ->post('/mobile-app-promo/shown')
            ->assertNoContent();

        $this->assertTrue($user->fresh()->mobile_app_promo_shown_at->equalTo($firstShownAt));
    }

    public function test_guest_cannot_mark_the_promo_as_shown(): void
    {
        $this->post('/mobile-app-promo/shown')
            ->assertRedirect('/login');
    }

    private function onboardedUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'parent',
            'onboarding_completed_at' => now(),
        ], $attributes));
    }
}
