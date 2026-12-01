<?php

namespace Tests\Feature\Auth;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\PremiumSubscription;
use App\Models\Referral;
use App\Models\User;
use App\Notifications\MagicLoginLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_request_magic_link_and_get_account_created(): void
    {
        Notification::fake();

        $response = $this->post('/magic-link/request', [
            'email' => 'test@example.com',
        ]);

        $user = User::where('email', 'test@example.com')->first();

        $this->assertNotNull($user);
        $this->assertSame('parent', $user->role);
        $this->assertNotNull($user->family_id);
        $this->assertDatabaseHas('families', ['id' => $user->family_id]);
        $this->assertDatabaseHas('family_members', [
            'family_id' => $user->family_id,
            'user_id' => $user->id,
            'role_in_family' => 'other',
            'is_primary' => true,
        ]);
        Notification::assertSentTo($user, MagicLoginLinkNotification::class);
        $response->assertSessionHasNoErrors();
    }

    public function test_new_magic_link_users_are_marked_as_registered_on_onboarding(): void
    {
        Notification::fake();

        $this->post('/magic-link/request', [
            'email' => 'meta-registration@example.com',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'meta-registration@example.com')->firstOrFail();
        $magicLink = null;
        Notification::assertSentTo($user, MagicLoginLinkNotification::class, function ($notification) use (&$magicLink) {
            $magicLink = $notification->magicLink;

            return true;
        });

        $this->assertStringContainsString('new_user=1', $magicLink);

        $this->get($magicLink)->assertRedirect(route('onboarding'));
        $this->assertAuthenticatedAs($user);

        $this->get(route('onboarding'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Index')
                ->where('justRegistered', 'magic_link'));
    }

    public function test_referral_premium_is_only_granted_after_email_verification(): void
    {
        Notification::fake();
        [$referrerFamily] = $this->referrerFixture(verified: true);

        $this->post('/register', $this->registrationData($referrerFamily->referral_code))
            ->assertSessionHasNoErrors();

        $referred = User::query()->where('email', 'referred@example.com')->firstOrFail();
        $referral = Referral::query()->where('referred_family_id', $referred->family_id)->firstOrFail();

        $this->assertSame('pending', $referral->status);
        $this->assertSame(0, PremiumSubscription::query()->count());

        $this->actingAs($referred)
            ->get($this->verificationUrl($referred))
            ->assertRedirect(route('dashboard', absolute: false).'?verified=1');

        $this->assertSame('rewarded', $referral->fresh()->status);
        $this->assertNotNull($referral->fresh()->rewarded_at);
        $this->assertDatabaseHas('premium_subscriptions', [
            'family_id' => $referrerFamily->id,
            'provider' => 'referral',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('premium_subscriptions', [
            'family_id' => $referred->family_id,
            'provider' => 'referral',
            'status' => 'active',
        ]);
    }

    public function test_referral_stays_pending_until_both_families_have_a_verified_parent(): void
    {
        Notification::fake();
        [$referrerFamily, $referrer] = $this->referrerFixture(verified: false);

        $this->post('/register', $this->registrationData($referrerFamily->referral_code))
            ->assertSessionHasNoErrors();

        $referred = User::query()->where('email', 'referred@example.com')->firstOrFail();
        $referral = Referral::query()->where('referred_family_id', $referred->family_id)->firstOrFail();

        $this->actingAs($referred)->get($this->verificationUrl($referred))->assertRedirect();

        $this->assertSame('pending', $referral->fresh()->status);
        $this->assertSame(0, PremiumSubscription::query()->count());

        $this->post('/logout')->assertRedirect('/');
        $this->actingAs($referrer)->get($this->verificationUrl($referrer))->assertRedirect();

        $this->assertSame('rewarded', $referral->fresh()->status);
        $this->assertSame(2, PremiumSubscription::query()->where('provider', 'referral')->count());
    }

    private function referrerFixture(bool $verified): array
    {
        $family = Family::query()->create([
            'name' => 'Referrer Family',
            'referral_code' => 'REFER123',
        ]);
        $factory = $verified ? User::factory() : User::factory()->unverified();
        $parent = $factory->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        FamilyMember::query()->create([
            'family_id' => $family->id,
            'user_id' => $parent->id,
            'role_in_family' => 'father',
            'is_primary' => true,
        ]);

        return [$family, $parent];
    }

    private function registrationData(string $referralCode): array
    {
        return [
            'name' => 'Referred Parent',
            'email' => 'referred@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role_in_family' => 'mother',
            'referral_code' => $referralCode,
            'add_child_now' => false,
        ];
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1((string) $user->email)],
        );
    }
}
