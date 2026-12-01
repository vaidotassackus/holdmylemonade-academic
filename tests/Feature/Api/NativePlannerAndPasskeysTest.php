<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\Goal;
use App\Models\Passkey;
use App\Models\User;
use App\Support\WebAuthn\Base64Url;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The weekly planner and a parent's passkeys as token routes for the
 * native app. Both share their logic with the web pages.
 */
class NativePlannerAndPasskeysTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::query()->create(['name' => 'Planner Family']);
        $this->parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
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
            'name' => 'Mila',
            'username' => 'planner-kid',
        ]);
    }

    public function test_parent_gets_three_weeks_to_choose_from(): void
    {
        Sanctum::actingAs($this->parent);

        $response = $this->getJson('/api/v1/weekly-planner?goals_per_kid=3&focus=recovery&week_intensity=light', ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('focus', 'recovery')
            ->assertJsonPath('week_intensity', 'light')
            ->assertJsonPath('goals_per_kid', 3)
            ->assertJsonPath('has_kids', true)
            ->assertJsonPath('kids.0.name', 'Mila')
            ->assertJsonCount(4, 'focus_modes')
            ->assertJsonCount(3, 'week_intensities')
            ->assertJsonCount(3, 'plans')
            ->assertJsonCount(3, 'plans.0.kids.0.items')
            ->assertJsonStructure([
                'seed',
                'week' => ['date_label', 'focus_summary', 'intensity_summary'],
                'plans' => [['rank', 'score', 'summary', 'kids' => [['id', 'name', 'items' => [['id', 'title', 'description', 'target_lemo', 'category_label', 'reason', 'locked']]]]]],
            ]);

        // Nothing that only the web page draws.
        $response->assertJsonMissingPath('fitness_model')
            ->assertJsonMissingPath('baselines')
            ->assertJsonMissingPath('plans.0.kids.0.items.0.create_href');
    }

    public function test_a_kept_goal_stays_in_every_plan(): void
    {
        Sanctum::actingAs($this->parent);

        $kept = $this->getJson('/api/v1/weekly-planner')->assertOk()->json('plans.0.kids.0.items.0.id');

        $plans = $this->getJson('/api/v1/weekly-planner?'.http_build_query(['locked' => [$kept]]))
            ->assertOk()
            ->assertJsonPath('locked', [$kept])
            ->json('plans');

        foreach ($plans as $plan) {
            $ids = collect($plan['kids'][0]['items'])->pluck('id');
            $this->assertContains($kept, $ids);
        }
    }

    public function test_applying_a_plan_creates_its_goals(): void
    {
        Sanctum::actingAs($this->parent);

        $planner = $this->getJson('/api/v1/weekly-planner?goals_per_kid=2')->assertOk()->json();
        $titles = collect($planner['plans'][1]['kids'][0]['items'])->pluck('title')->all();

        $this->postJson('/api/v1/weekly-planner/apply', [
            'rank' => 2,
            'focus' => $planner['focus'],
            'week_intensity' => $planner['week_intensity'],
            'goals_per_kid' => 2,
            'seed' => $planner['seed'],
        ])->assertOk()->assertJsonPath('created_count', 2);

        $created = Goal::query()->where('child_id', $this->kid->id)->get();
        $this->assertCount(2, $created);
        $this->assertEqualsCanonicalizing($titles, $created->pluck('title')->all());
        $this->assertTrue($created->every(fn (Goal $goal) => $goal->status === Goal::STATUS_ACTIVE));

        $this->postJson('/api/v1/weekly-planner/apply', [
            'rank' => 9,
            'focus' => 'balanced',
            'week_intensity' => 'normal',
            'goals_per_kid' => 2,
        ])->assertStatus(422);
    }

    public function test_the_planner_is_for_parents(): void
    {
        Sanctum::actingAs($this->kid);

        $this->getJson('/api/v1/weekly-planner')->assertForbidden();
        $this->postJson('/api/v1/weekly-planner/apply', [
            'rank' => 1, 'focus' => 'balanced', 'week_intensity' => 'normal', 'goals_per_kid' => 2,
        ])->assertForbidden();
    }

    public function test_parent_adds_a_passkey_and_signs_in_with_it(): void
    {
        Sanctum::actingAs($this->parent);

        $this->getJson('/api/v1/passkeys')->assertOk()->assertJsonCount(0, 'passkeys');

        $options = $this->postJson('/api/v1/passkeys/options')
            ->assertOk()
            ->assertJsonPath('publicKey.rp.id', config('passkeys.rp_id'))
            ->assertJsonPath('publicKey.user.id', Base64Url::encode((string) $this->parent->id))
            ->assertJsonStructure(['challenge_id', 'publicKey' => ['challenge', 'user' => ['name', 'displayName']]])
            ->json();

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $credentialId = Base64Url::encode(random_bytes(20));
        $registration = $this->registration($key, $credentialId, $options['publicKey']['challenge']);

        $this->postJson('/api/v1/passkeys', array_merge($registration, [
            'challenge_id' => $options['challenge_id'],
            'label' => 'iPhone',
        ]))->assertCreated()->assertJsonPath('passkey.name', 'iPhone');

        $passkey = Passkey::query()->where('user_id', $this->parent->id)->sole();
        $this->assertSame($credentialId, $passkey->credential_id);

        // The challenge is spent.
        $this->postJson('/api/v1/passkeys', array_merge($registration, [
            'challenge_id' => $options['challenge_id'],
        ]))->assertStatus(422);

        $this->getJson('/api/v1/passkeys')
            ->assertOk()
            ->assertJsonCount(1, 'passkeys')
            ->assertJsonPath('passkeys.0.name', 'iPhone');

        // The stored key is the real one: the passkey signs the parent in.
        $this->app['auth']->forgetGuards();
        $login = $this->postJson('/api/v1/auth/passkey/options')->assertOk()->json();
        $this->postJson('/api/v1/auth/passkey/verify', array_merge(
            $this->assertion($key, $credentialId, $login['publicKey']['challenge']),
            ['challenge_id' => $login['challenge_id'], 'device_name' => 'iPhone'],
        ))->assertOk()->assertJsonPath('user.id', $this->parent->id);
    }

    public function test_a_registration_needs_the_challenge_issued_to_that_parent(): void
    {
        $other = User::factory()->create(['role' => 'parent', 'family_id' => $this->family->id]);

        Sanctum::actingAs($other);
        $options = $this->postJson('/api/v1/passkeys/options')->assertOk()->json();

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $registration = $this->registration($key, Base64Url::encode(random_bytes(20)), $options['publicKey']['challenge']);

        Sanctum::actingAs($this->parent);
        $this->postJson('/api/v1/passkeys', array_merge($registration, [
            'challenge_id' => $options['challenge_id'],
        ]))->assertStatus(422);

        $this->assertSame(0, Passkey::query()->count());
    }

    public function test_parent_removes_only_their_own_passkey(): void
    {
        $mine = Passkey::query()->create([
            'user_id' => $this->parent->id,
            'name' => 'Mine',
            'credential_id' => 'mine-credential',
            'public_key' => 'pem',
            'sign_count' => 0,
        ]);
        $other = User::factory()->create(['role' => 'parent', 'family_id' => $this->family->id]);
        $theirs = Passkey::query()->create([
            'user_id' => $other->id,
            'name' => 'Theirs',
            'credential_id' => 'their-credential',
            'public_key' => 'pem',
            'sign_count' => 0,
        ]);

        Sanctum::actingAs($this->parent);
        $this->deleteJson("/api/v1/passkeys/{$theirs->id}")->assertForbidden();
        $this->deleteJson("/api/v1/passkeys/{$mine->id}")->assertOk()->assertJsonPath('removed', true);

        $this->assertNull(Passkey::query()->find($mine->id));
        $this->assertNotNull(Passkey::query()->find($theirs->id));

        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/passkeys')->assertForbidden();
        $this->postJson('/api/v1/passkeys/options')->assertForbidden();
    }

    /**
     * What iOS sends for a new passkey: client data with the challenge and
     * a "none" attestation whose authenticator data carries the credential
     * id and its ES256 public key (COSE).
     */
    private function registration(\OpenSSLAsymmetricKey $key, string $credentialId, string $challenge): array
    {
        $origin = collect(config('passkeys.allowed_origins'))->first();
        $clientDataJson = json_encode([
            'type' => 'webauthn.create',
            'challenge' => $challenge,
            'origin' => $origin,
        ]);

        $ec = openssl_pkey_get_details($key)['ec'];
        $coseKey = "\xA5"                  // map of 5
            ."\x01\x02"                    // kty: EC2
            ."\x03\x26"                    // alg: ES256 (-7)
            ."\x20\x01"                    // crv: P-256
            ."\x21\x58\x20".str_pad($ec['x'], 32, "\x00", STR_PAD_LEFT)
            ."\x22\x58\x20".str_pad($ec['y'], 32, "\x00", STR_PAD_LEFT);

        $rawId = Base64Url::decode($credentialId, 'passkey', 'bad');
        $authData = hash('sha256', (string) config('passkeys.rp_id'), true)
            .chr(0x45)                     // user present, verified, attested data
            .pack('N', 0)
            .str_repeat("\x00", 16)        // AAGUID
            .pack('n', strlen($rawId))
            .$rawId
            .$coseKey;

        $attestation = "\xA3"
            ."\x63fmt"."\x64none"
            ."\x67attStmt"."\xA0"
            ."\x68authData"."\x58".chr(strlen($authData)).$authData;

        return [
            'credential_id' => $credentialId,
            'client_data_json' => Base64Url::encode($clientDataJson),
            'attestation_object' => Base64Url::encode($attestation),
        ];
    }

    private function assertion(\OpenSSLAsymmetricKey $key, string $credentialId, string $challenge): array
    {
        $origin = collect(config('passkeys.allowed_origins'))->first();
        $clientDataJson = json_encode([
            'type' => 'webauthn.get',
            'challenge' => $challenge,
            'origin' => $origin,
        ]);
        $authenticatorData = hash('sha256', (string) config('passkeys.rp_id'), true)
            .chr(0x05)
            .pack('N', 1);
        openssl_sign($authenticatorData.hash('sha256', $clientDataJson, true), $signature, $key, OPENSSL_ALGO_SHA256);

        return [
            'credential_id' => $credentialId,
            'client_data_json' => Base64Url::encode($clientDataJson),
            'authenticator_data' => Base64Url::encode($authenticatorData),
            'signature' => Base64Url::encode($signature),
        ];
    }
}
