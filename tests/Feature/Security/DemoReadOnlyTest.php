<?php

namespace Tests\Feature\Security;

use App\Models\Family;
use App\Models\User;
use Database\Seeders\DemoFamilySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DemoReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_demo_password_is_not_a_regular_web_or_api_login(): void
    {
        $this->seed(DemoFamilySeeder::class);
        $parent = User::where('email', 'demo-parent@holdmylemonade.com')->firstOrFail();
        $this->assertFalse(Hash::check('demo-parent-password-not-used', $parent->password));
        $parent->update(['password' => Hash::make('Known-demo-password-123!')]);
        $data = ['login' => $parent->email, 'password' => 'Known-demo-password-123!'];

        $this->postJson('/login', $data)->assertUnprocessable()->assertJsonValidationErrors('login');
        $this->assertGuest();
        $this->postJson('/api/v1/auth/login', $data)->assertUnprocessable()->assertJsonValidationErrors('login');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->get('/demo/start/parent')->assertRedirect('/app');
        $this->assertAuthenticated();
    }

    public function test_demo_family_member_cannot_write_without_a_demo_session_flag(): void
    {
        $family = Family::forceCreate(['name' => 'Isolated demo', 'is_demo' => true]);
        $parent = User::factory()->create([
            'email' => 'renamed-demo@example.test', 'role' => 'parent', 'family_id' => $family->id,
        ]);

        $this->actingAs($parent)->postJson('/onboarding/child', [
            'name' => 'Blocked', 'username' => 'blocked-child',
        ])->assertForbidden()->assertJsonPath('message', 'demo_blocked');
        $this->assertDatabaseCount('users', 1);
        $this->patchJson('/profile', ['name' => 'Changed', 'email' => 'new@example.test'])->assertForbidden();
        $this->assertSame('renamed-demo@example.test', $parent->fresh()->email);
    }

    public function test_existing_bearer_token_cannot_mutate_demo_family_and_can_be_revoked(): void
    {
        $family = Family::forceCreate(['name' => 'Isolated demo', 'is_demo' => true]);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id]);
        $token = $parent->createToken('old-device');

        $this->withToken($token->plainTextToken)->postJson('/api/v1/awards', [
            'title' => 'Blocked', 'price_lemo' => 1,
        ])->assertForbidden()->assertJsonPath('message', 'demo_blocked');
        $this->assertDatabaseCount('awards', 0);

        Auth::forgetGuards();
        $this->withToken($token->plainTextToken)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_real_family_can_complete_its_normal_onboarding(): void
    {
        $family = Family::create(['name' => 'Real family']);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id]);
        $this->actingAs($parent)->postJson('/onboarding/child', [
            'name' => 'Allowed', 'username' => 'allowed-child',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', ['username' => 'allowed-child', 'family_id' => $family->id]);
    }

    public function test_demo_identity_survives_email_changes_and_regular_passwords(): void
    {
        $family = Family::forceCreate(['name' => 'Marked demo', 'is_demo' => true]);
        $parent = User::factory()->create([
            'role' => 'parent', 'family_id' => $family->id,
            'email' => 'renamed-demo@example.test', 'password' => Hash::make('Known-password-123!'),
        ]);
        $data = ['login' => $parent->email, 'password' => 'Known-password-123!'];
        $this->postJson('/login', $data)->assertUnprocessable()->assertJsonValidationErrors('login');
        $this->postJson('/api/v1/auth/login', $data)->assertUnprocessable()->assertJsonValidationErrors('login');
        $this->assertGuest();
    }

    public function test_existing_demo_credentials_are_revoked_without_touching_real_families(): void
    {
        Schema::table('families', fn ($table) => $table->dropColumn('is_demo'));
        $demo = Family::create(['name' => 'Legacy demo']);
        $demoParent = User::factory()->create([
            'email' => 'demo-parent@holdmylemonade.com', 'family_id' => $demo->id,
            'password' => Hash::make('demo-parent-password-not-used'), 'remember_token' => 'old-remember-token',
        ]);
        $renamedMember = User::factory()->create(['email' => 'renamed@example.test', 'family_id' => $demo->id]);
        $real = Family::create(['name' => 'Real family']);
        $realParent = User::factory()->create(['family_id' => $real->id]);
        $realHash = $realParent->password;
        $realToken = $realParent->createToken('real-device');
        $demoParent->createToken('old-demo-device');
        $renamedMember->createToken('old-renamed-demo-device');

        $migration = require database_path('migrations/2026_10_23_000001_mark_demo_families_read_only.php');
        $migration->up();

        $this->assertTrue($demo->fresh()->is_demo);
        $this->assertFalse($real->fresh()->is_demo);
        $this->assertFalse(Hash::check('demo-parent-password-not-used', $demoParent->fresh()->password));
        $this->assertNull($demoParent->fresh()->remember_token);
        $this->assertSame($realHash, $realParent->fresh()->password);
        $this->assertSame([$realToken->accessToken->id], DB::table('personal_access_tokens')->pluck('id')->all());
    }
}
