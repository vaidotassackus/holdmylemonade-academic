<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Profile photos for the native app: your own, and a family member's.
 */
class NativePhotosTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_media');

        $this->family = Family::query()->create(['name' => 'Photo Family']);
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
            'username' => 'photo-kid',
        ]);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('me.jpg', 400, 400);
    }

    public function test_anyone_sets_and_removes_their_own_photo(): void
    {
        Sanctum::actingAs($this->kid);

        $url = $this->post('/api/v1/me/photo', ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertOk()
            ->json('avatar_url');

        $this->assertStringContainsString('/family-media/avatars/', $url);
        $path = $this->kid->fresh()->avatar_path;
        Storage::disk('private_media')->assertExists($path);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('avatar_url', $url);

        $this->deleteJson('/api/v1/me/photo')->assertOk()->assertJsonPath('avatar_url', null);
        $this->assertNull($this->kid->fresh()->avatar_path);
        Storage::disk('private_media')->assertMissing($path);
    }

    public function test_a_photo_must_be_an_image(): void
    {
        Sanctum::actingAs($this->parent);

        $this->post('/api/v1/me/photo', [
            'photo' => UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertNull($this->parent->fresh()->avatar_path);
    }

    public function test_parent_sets_and_removes_a_kids_photo(): void
    {
        Sanctum::actingAs($this->parent);

        $this->post("/api/v1/family/members/{$this->kid->id}/photo", ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('id', $this->kid->id);
        $this->assertNotNull($this->kid->fresh()->avatar_path);

        $this->getJson('/api/v1/kids')->assertOk();

        $this->deleteJson("/api/v1/family/members/{$this->kid->id}/photo")->assertOk();
        $this->assertNull($this->kid->fresh()->avatar_path);
    }

    public function test_member_photos_stay_inside_the_family_and_with_parents(): void
    {
        $otherFamily = Family::query()->create(['name' => 'Other Family']);
        $stranger = User::factory()->create(['role' => 'kid', 'family_id' => $otherFamily->id]);

        Sanctum::actingAs($this->parent);
        $this->post("/api/v1/family/members/{$stranger->id}/photo", ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertForbidden();

        $sibling = User::factory()->create(['role' => 'kid', 'family_id' => $this->family->id]);
        Sanctum::actingAs($this->kid);
        $this->post("/api/v1/family/members/{$sibling->id}/photo", ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->assertNull($stranger->fresh()->avatar_path);
        $this->assertNull($sibling->fresh()->avatar_path);
    }

    public function test_only_the_primary_parent_sets_another_adults_photo(): void
    {
        $second = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
            'onboarding_completed_at' => now(),
        ]);
        FamilyMember::query()->create([
            'user_id' => $second->id,
            'family_id' => $this->family->id,
            'role_in_family' => 'father',
            'is_primary' => false,
        ]);

        Sanctum::actingAs($second);
        $this->post("/api/v1/family/members/{$this->parent->id}/photo", ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertForbidden();

        Sanctum::actingAs($this->parent);
        $this->post("/api/v1/family/members/{$second->id}/photo", ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertOk();
        $this->assertNotNull($second->fresh()->avatar_path);
    }

    public function test_a_stored_photo_is_served_to_a_bearer_token(): void
    {
        // A real token: the media route checks the web guard, then Sanctum.
        $token = $this->parent->createToken('native-test')->plainTextToken;
        $headers = ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token];

        $url = $this->post('/api/v1/me/photo', ['photo' => $this->photo()], $headers)
            ->assertOk()
            ->json('avatar_url');
        $path = parse_url($url, PHP_URL_PATH);

        // Each real request starts on the web guard; the upload above left
        // this test process on Sanctum.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->get($path, ['Authorization' => 'Bearer '.$token])->assertOk();

        // Without the token the photo stays private.
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->get($path)->assertStatus(401);
    }
}
