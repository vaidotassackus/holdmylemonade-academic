<?php

namespace Tests\Feature\Api;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\Goal;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Endpoints the native iOS app (v2) needs that used to exist only behind a
 * web session.
 */
class NativeAppApiTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::query()->create(['name' => 'Native Family']);
        $this->parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
            'password' => Hash::make('Old-Password-123!'),
            'onboarding_completed_at' => now(),
        ]);
        FamilyMember::query()->create([
            'user_id' => $this->parent->id,
            'family_id' => $this->family->id,
            'role_in_family' => 'mother',
            'is_primary' => true,
        ]);
        $this->kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $this->family->id,
            'username' => 'native-kid',
        ]);
    }

    public function test_me_returns_a_curated_profile(): void
    {
        Sanctum::actingAs($this->parent);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('id', $this->parent->id)
            ->assertJsonPath('role', 'parent')
            ->assertJsonPath('is_primary_adult', true)
            ->assertJsonPath('family.id', $this->family->id)
            ->assertJsonPath('notification_prefs.push_enabled', true)
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('google_id')
            ->assertJsonMissingPath('remember_token');
    }

    public function test_me_shares_the_family_streak_bonus_rule_with_kids(): void
    {
        $this->family->forceFill([
            'streak_bonus_enabled' => true,
            'streak_bonus_type' => 'percent',
            'streak_bonus_value' => 15,
            'streak_bonus_milestone' => 5,
        ])->save();
        Sanctum::actingAs($this->kid);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('family.streak_bonus.enabled', true)
            ->assertJsonPath('family.streak_bonus.type', 'percent')
            ->assertJsonPath('family.streak_bonus.value', 15)
            ->assertJsonPath('family.streak_bonus.milestone', 5);
    }

    public function test_a_parent_can_open_a_kid_session_on_their_phone(): void
    {
        Sanctum::actingAs($this->parent);

        $response = $this->postJson("/api/v1/kids/{$this->kid->id}/session")
            ->assertOk()
            ->assertJsonPath('user.id', $this->kid->id)
            ->assertJsonPath('user.role', 'kid');

        $token = $response->json('token');
        $this->assertNotEmpty($token);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $this->kid->id,
            'name' => 'kid-mode:'.$this->parent->id,
        ]);

        // The token signs in as the kid, not the parent.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('id', $this->kid->id)
            ->assertJsonPath('role', 'kid');
    }

    public function test_kid_sessions_stay_inside_the_family_and_need_a_parent(): void
    {
        $otherFamily = Family::query()->create(['name' => 'Other Family']);
        $otherKid = User::factory()->create(['role' => 'kid', 'family_id' => $otherFamily->id]);

        Sanctum::actingAs($this->parent);
        $this->postJson("/api/v1/kids/{$otherKid->id}/session")->assertForbidden();

        Sanctum::actingAs($this->kid);
        $this->postJson("/api/v1/kids/{$this->kid->id}/session")->assertForbidden();

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $otherKid->id]);
    }

    public function test_native_app_language_sets_the_api_language_and_remembers_it(): void
    {
        Sanctum::actingAs($this->parent);

        $this->withHeaders([
            'Accept-Language' => 'lt-LT,lt;q=0.9,en;q=0.8',
            'X-HML-Client' => 'HoldMyLemonadeNative/ios',
        ])
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('locale', 'lt');

        $this->assertSame('lt', app()->getLocale());
        $this->assertSame('lt', $this->parent->fresh()->last_locale);
    }

    /**
     * The Chrome extension and the v1 Siri shortcuts send their browser or
     * device language. They must not flip the push language set on the web.
     */
    public function test_other_api_clients_leave_the_language_and_last_locale_alone(): void
    {
        $this->parent->forceFill(['last_locale' => 'lt'])->save();
        Sanctum::actingAs($this->parent);

        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->getJson('/api/v1/extension/family')
            ->assertOk();
        $this->withHeader('Accept-Language', 'de-DE')
            ->getJson('/api/v1/goals?paginate=false')
            ->assertOk();

        $this->assertSame('en', app()->getLocale());
        $this->assertSame('lt', $this->parent->fresh()->last_locale);
    }

    public function test_a_client_header_from_someone_else_is_ignored(): void
    {
        $this->parent->forceFill(['last_locale' => 'lt'])->save();
        Sanctum::actingAs($this->parent);

        $this->withHeaders(['Accept-Language' => 'de-DE', 'X-HML-Client' => 'chrome-extension'])
            ->getJson('/api/v1/me')
            ->assertOk();

        $this->assertSame('lt', $this->parent->fresh()->last_locale);
    }

    public function test_unsupported_language_leaves_the_locale_alone(): void
    {
        $this->parent->forceFill(['last_locale' => 'de'])->save();
        Sanctum::actingAs($this->parent);

        $this->withHeaders(['Accept-Language' => 'fr-FR', 'X-HML-Client' => 'HoldMyLemonadeNative/ios'])
            ->getJson('/api/v1/me')
            ->assertOk();

        $this->assertSame('de', $this->parent->fresh()->last_locale);
    }

    public function test_notification_preferences_update_only_the_sent_keys(): void
    {
        Sanctum::actingAs($this->parent);

        $this->patchJson('/api/v1/me/notifications', [
            'notifications' => ['push_goal_completed' => false],
        ])
            ->assertOk()
            ->assertJsonPath('notification_prefs.push_goal_completed', false)
            ->assertJsonPath('notification_prefs.push_enabled', true);

        $this->assertFalse($this->parent->fresh()->notificationEnabled('push_goal_completed'));
    }

    public function test_unknown_notification_keys_are_rejected(): void
    {
        Sanctum::actingAs($this->parent);

        $this->patchJson('/api/v1/me/notifications', [
            'notifications' => ['not_a_real_pref' => false],
        ])->assertStatus(422);
    }

    public function test_password_change_revokes_old_tokens_and_returns_a_new_one(): void
    {
        $oldToken = $this->parent->createToken('mobile-test-device')->plainTextToken;

        $response = $this->withToken($oldToken)
            ->putJson('/api/v1/me/password', [
                'current_password' => 'Old-Password-123!',
                'password' => 'New-Lemonade-456!x',
                'password_confirmation' => 'New-Lemonade-456!x',
            ])
            ->assertOk()
            ->assertJsonStructure(['token']);

        $this->assertTrue(Hash::check('New-Lemonade-456!x', $this->parent->fresh()->password));
        $this->assertSame(1, $this->parent->tokens()->count());
        $this->assertSame('mobile-test-device', $this->parent->tokens()->first()->name);

        $this->app['auth']->forgetGuards();
        $this->withToken($oldToken)->getJson('/api/v1/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk();
    }

    public function test_password_change_needs_the_current_password(): void
    {
        Sanctum::actingAs($this->parent);

        $this->putJson('/api/v1/me/password', [
            'current_password' => 'wrong',
            'password' => 'New-Lemonade-456!x',
            'password_confirmation' => 'New-Lemonade-456!x',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');
    }

    public function test_account_deletion_requires_explicit_confirmation(): void
    {
        Sanctum::actingAs($this->parent);

        $this->deleteJson('/api/v1/me')->assertStatus(422);
        $this->deleteJson('/api/v1/me', ['confirm' => 'yes'])->assertStatus(422);

        $this->assertNotNull($this->parent->fresh());
    }

    public function test_last_parent_deleting_their_account_removes_the_family_and_tokens(): void
    {
        $this->parent->createToken('mobile-a');
        Sanctum::actingAs($this->parent);

        $this->deleteJson('/api/v1/me', ['confirm' => 'DELETE'])
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertNull(User::find($this->parent->id));
        $this->assertNull(Family::find($this->family->id));
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $this->parent->id,
        ]);
    }

    public function test_family_stays_when_another_adult_can_take_over(): void
    {
        $otherParent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
        ]);
        $goal = $this->goal(Goal::STATUS_ACTIVE, ['created_by' => $this->parent->id]);
        Sanctum::actingAs($this->parent);

        $this->deleteJson('/api/v1/me', ['confirm' => 'DELETE'])->assertOk();

        $this->assertNotNull(Family::find($this->family->id));
        $this->assertSame($otherParent->id, $goal->fresh()->created_by);
    }

    public function test_web_settings_still_delete_accounts(): void
    {
        $this->actingAs($this->parent)
            ->delete('/settings/account')
            ->assertRedirect('/');

        $this->assertNull(User::find($this->parent->id));
    }

    public function test_parent_can_delete_an_open_goal_through_the_api(): void
    {
        $goal = $this->goal(Goal::STATUS_ACTIVE);
        Sanctum::actingAs($this->parent);

        $this->deleteJson("/api/v1/goals/{$goal->id}")
            ->assertOk()
            ->assertJsonPath('id', $goal->id);

        $this->assertNull(Goal::find($goal->id));
    }

    public function test_parent_cannot_delete_another_familys_goal(): void
    {
        $otherFamily = Family::query()->create(['name' => 'Other']);
        $otherKid = User::factory()->create(['role' => 'kid', 'family_id' => $otherFamily->id]);
        $goal = Goal::query()->create([
            'family_id' => $otherFamily->id,
            'child_id' => $otherKid->id,
            'title' => 'Not yours',
            'target_lemo' => 3,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $otherKid->id,
        ]);
        Sanctum::actingAs($this->parent);

        $this->deleteJson("/api/v1/goals/{$goal->id}")->assertForbidden();
        $this->assertNotNull(Goal::find($goal->id));
    }

    public function test_kid_still_deletes_only_their_own_pending_goal(): void
    {
        $goal = $this->goal(Goal::STATUS_PENDING, ['created_by' => $this->kid->id]);
        Sanctum::actingAs($this->kid);

        $this->deleteJson("/api/v1/goals/{$goal->id}")->assertOk();
        $this->assertNull(Goal::find($goal->id));
    }

    public function test_parent_can_reopen_and_praise_a_completed_goal(): void
    {
        Sanctum::actingAs($this->parent);
        $goal = $this->goal(Goal::STATUS_ACTIVE, ['target_lemo' => 6]);
        $this->postJson("/api/v1/goals/{$goal->id}/complete")->assertOk();
        $this->assertSame(6, (int) WalletTransaction::where('user_id', $this->kid->id)->sum('amount'));

        $this->postJson("/api/v1/goals/{$goal->id}/praise")->assertCreated();
        $this->postJson("/api/v1/goals/{$goal->id}/praise")->assertOk()->assertJsonPath('created', false);

        $this->postJson("/api/v1/goals/{$goal->id}/reopen")->assertOk();
        $this->assertSame(Goal::STATUS_ACTIVE, $goal->fresh()->status);
        $this->assertSame(0, (int) WalletTransaction::where('user_id', $this->kid->id)->sum('amount'));
    }

    public function test_kid_cannot_use_parent_goal_actions(): void
    {
        $goal = $this->goal(Goal::STATUS_COMPLETED);
        Sanctum::actingAs($this->kid);

        $this->postJson("/api/v1/goals/{$goal->id}/reopen")->assertForbidden();
        $this->postJson("/api/v1/goals/{$goal->id}/praise")->assertForbidden();
        $this->postJson('/api/v1/goals/bulk-delete', ['ids' => [$goal->id]])->assertForbidden();
    }

    public function test_parent_can_reject_a_purchase_and_the_kid_is_refunded(): void
    {
        $award = Award::query()->create([
            'family_id' => $this->family->id,
            'title' => 'Ice cream',
            'price_lemo' => 10,
            'created_by' => $this->parent->id,
        ]);
        WalletTransaction::query()->create(['user_id' => $this->kid->id, 'amount' => 10, 'reason' => 'seed']);

        Sanctum::actingAs($this->kid);
        $this->postJson("/api/v1/awards/{$award->id}/redeem")->assertOk();
        $redemption = AwardRedemption::query()->where('child_id', $this->kid->id)->firstOrFail();
        $this->assertSame(0, (int) WalletTransaction::where('user_id', $this->kid->id)->sum('amount'));

        $this->postJson("/api/v1/redemptions/{$redemption->id}/reject")->assertForbidden();

        Sanctum::actingAs($this->parent);
        $this->postJson("/api/v1/redemptions/{$redemption->id}/reject", [
            'rejection_reason_code' => 'not_now',
        ])->assertOk();

        $this->assertSame('rejected', $redemption->fresh()->status);
        $this->assertSame(10, (int) WalletTransaction::where('user_id', $this->kid->id)->sum('amount'));
    }

    public function test_parent_manages_kids_and_their_lemo_through_the_api(): void
    {
        Sanctum::actingAs($this->parent);

        $this->getJson('/api/v1/kids')
            ->assertOk()
            ->assertJsonPath('kids.0.id', $this->kid->id);

        $created = $this->postJson('/api/v1/kids', [
            'name' => 'Ona',
            'username' => 'ona-native',
            'password' => 'Lemonade-789!',
        ])->assertOk();
        $this->assertCount(2, $created->json('kids'));
        $ona = User::query()->where('username', 'ona-native')->firstOrFail();
        $this->assertSame('kid', $ona->role);
        $this->assertTrue(Hash::check('Lemonade-789!', $ona->password));
        $this->assertSame($this->family->id, $ona->family_id);

        $this->postJson("/api/v1/kids/{$ona->id}/give-lemo", ['amount' => 7, 'reason' => 'Helped'])
            ->assertOk();
        $this->postJson("/api/v1/kids/{$ona->id}/take-lemo", ['amount' => 2, 'reason' => 'Oops'])
            ->assertOk();
        $this->assertSame(5, (int) WalletTransaction::where('user_id', $ona->id)->sum('amount'));

        $this->putJson("/api/v1/kids/{$ona->id}", ['name' => 'Ona Maria', 'username' => 'ona-native'])
            ->assertOk();
        $this->assertSame('Ona Maria', $ona->fresh()->name);

        $this->deleteJson("/api/v1/kids/{$ona->id}")->assertOk();
        $this->assertNull(User::find($ona->id));
    }

    public function test_lemo_can_be_given_and_taken_without_a_reason(): void
    {
        Sanctum::actingAs($this->parent);

        $this->postJson("/api/v1/kids/{$this->kid->id}/give-lemo", ['amount' => 10])->assertOk();
        $this->postJson("/api/v1/kids/{$this->kid->id}/take-lemo", ['amount' => 4])->assertOk();

        $this->assertSame(6, (int) WalletTransaction::where('user_id', $this->kid->id)->sum('amount'));
    }

    public function test_kid_can_be_added_with_only_a_name_and_username(): void
    {
        Sanctum::actingAs($this->parent);

        $this->postJson('/api/v1/kids', ['name' => 'Only Name', 'username' => 'only-name'])->assertOk();
        $this->assertNull(User::query()->where('username', 'only-name')->value('email'));
    }

    public function test_kid_cannot_manage_kids(): void
    {
        Sanctum::actingAs($this->kid);

        $this->getJson('/api/v1/kids')->assertForbidden();
        $this->postJson("/api/v1/kids/{$this->kid->id}/give-lemo", ['amount' => 100])->assertForbidden();
    }

    public function test_parent_cannot_touch_another_familys_kid(): void
    {
        $otherFamily = Family::query()->create(['name' => 'Other']);
        $otherKid = User::factory()->create(['role' => 'kid', 'family_id' => $otherFamily->id]);
        Sanctum::actingAs($this->parent);

        $this->postJson("/api/v1/kids/{$otherKid->id}/give-lemo", ['amount' => 5])
            ->assertStatus(403);
        $this->assertSame(0, (int) WalletTransaction::where('user_id', $otherKid->id)->sum('amount'));
    }

    public function test_dashboard_activity_and_family_streaks_work_with_a_token(): void
    {
        $this->goal(Goal::STATUS_ACTIVE);
        Sanctum::actingAs($this->parent);

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonStructure(['goals' => ['open', 'pending'], 'awards', 'today']);
        $this->getJson('/api/v1/activity')
            ->assertOk()
            ->assertJsonStructure(['activities']);
        $this->getJson('/api/v1/family/streaks')
            ->assertOk()
            ->assertJsonStructure(['streaks']);
    }

    public function test_the_broken_grant_route_is_gone(): void
    {
        $goal = $this->goal(Goal::STATUS_ACTIVE);
        Sanctum::actingAs($this->parent);

        $this->postJson("/api/v1/goals/{$goal->id}/grant")->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function goal(string $status, array $attributes = []): Goal
    {
        return Goal::query()->create(array_merge([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'title' => 'Feed the cat',
            'target_lemo' => 4,
            'progress_lemo' => $status === Goal::STATUS_COMPLETED ? 4 : 0,
            'status' => $status,
            'created_by' => $this->parent->id,
            'completed_at' => $status === Goal::STATUS_COMPLETED ? now() : null,
        ], $attributes));
    }
}
