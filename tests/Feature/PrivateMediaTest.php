<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Goal;
use App\Models\GoalOccurrence;
use App\Models\Submission;
use App\Models\User;
use App\Support\AvatarManager;
use App\Support\PrivateMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private User $kid;

    private User $sibling;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private_media');
        Storage::fake('public');
        $family = Family::create(['name' => 'Private family']);
        $this->parent = User::factory()->create(['family_id' => $family->id, 'role' => 'parent', 'onboarding_completed_at' => now()]);
        $this->kid = User::factory()->create(['family_id' => $family->id, 'role' => 'kid', 'avatar_path' => 'avatars/kid.jpg']);
        $this->sibling = User::factory()->create(['family_id' => $family->id, 'role' => 'kid']);
        $other = Family::create(['name' => 'Other family']);
        $this->outsider = User::factory()->create(['family_id' => $other->id, 'role' => 'parent']);
        Storage::disk('private_media')->put('avatars/kid.jpg', 'private photo');
    }

    public function test_avatar_requires_current_family_membership_even_with_known_url(): void
    {
        $url = AvatarManager::url($this->kid->avatar_path);
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->outsider)->get($url)->assertNotFound();
        foreach ([$this->parent, $this->kid, $this->sibling] as $viewer) {
            $response = $this->actingAs($viewer)->get($url)->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        }
        $this->kid->update(['family_id' => $this->outsider->family_id]);
        $this->actingAs($this->parent)->get($url)->assertNotFound();
        $this->actingAs($this->outsider)->get($url)->assertOk();
    }

    public function test_bearer_media_access_expires_when_token_is_revoked(): void
    {
        $token = $this->parent->createToken('media-test');
        $url = AvatarManager::url($this->kid->avatar_path);
        $this->withToken($token->plainTextToken)->getJson($url)->assertOk();
        $token->accessToken->delete();
        auth()->forgetGuards();
        $this->withToken($token->plainTextToken)->getJson($url)->assertUnauthorized();
    }

    public function test_familyless_users_do_not_share_avatars(): void
    {
        $this->kid->update(['family_id' => null]);
        $this->parent->update(['family_id' => null]);
        $url = AvatarManager::url($this->kid->avatar_path);
        $this->actingAs($this->parent)->get($url)->assertNotFound();
        $this->actingAs($this->kid)->get($url)->assertOk();
    }

    public function test_evidence_is_only_visible_to_own_child_and_current_family_parents(): void
    {
        $submission = $this->submission();
        Storage::disk('private_media')->put('evidence/task.mp4', 'video content');
        $url = $submission->evidence_url;
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->outsider)->get($url)->assertNotFound();
        $this->actingAs($this->sibling)->get($url)->assertNotFound();
        $this->actingAs($this->kid)->get($url)->assertOk();
        $this->actingAs($this->parent)->get($url)->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $submission->occurrence->goal->update(['family_id' => $this->outsider->family_id]);
        $this->actingAs($this->parent)->get($url)->assertNotFound();
        $this->actingAs($this->kid)->get($url)->assertNotFound();
    }

    public function test_old_urls_missing_files_or_orphans_cannot_be_served(): void
    {
        Storage::disk('public')->put('avatars/kid.jpg', 'old copy');
        $this->actingAs($this->parent)->get('/storage/avatars/kid.jpg')->assertNotFound();
        $this->get('/storage/evidence/task.mp4')->assertNotFound();
        Storage::disk('private_media')->delete('avatars/kid.jpg');
        $this->get(AvatarManager::url('avatars/kid.jpg'))->assertNotFound();
        Storage::disk('private_media')->put('avatars/orphan.jpg', 'orphan');
        $this->get(AvatarManager::url('avatars/orphan.jpg'))->assertNotFound();
        foreach (['../secret', 'avatars/../secret.jpg', 'https://host/photo.jpg', '/storage/avatars/kid.jpg', 'avatars/test.svg'] as $path) {
            $this->assertNull(AvatarManager::url($path));
        }
    }

    public function test_uploads_are_private_and_old_photo_is_revoked(): void
    {
        $oldUrl = AvatarManager::url($this->kid->avatar_path);
        $response = $this->actingAs($this->parent)->post('/family/members/'.$this->kid->id.'/photo', [
            'photo' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertOk();
        $newPath = $this->kid->fresh()->avatar_path;
        Storage::disk('private_media')->assertExists($newPath);
        Storage::disk('public')->assertMissing($newPath);
        Storage::disk('private_media')->assertMissing('avatars/kid.jpg');
        $this->get($oldUrl)->assertNotFound();
        $this->get($response->json('avatar_url'))->assertOk();
    }

    public function test_evidence_upload_replaces_private_file_and_enforces_ownership(): void
    {
        $submission = $this->submission();
        Storage::disk('private_media')->put('evidence/task.mp4', 'old video');
        $endpoint = '/api/v1/occurrences/'.$submission->goal_occurrence_id.'/evidence';
        $this->actingAs($this->outsider)->postJson($endpoint, ['evidence' => UploadedFile::fake()->image('proof.jpg')])->assertForbidden();
        $this->actingAs($this->kid)->postJson($endpoint, [])->assertUnprocessable();
        $response = $this->postJson($endpoint, ['evidence' => UploadedFile::fake()->image('proof.jpg')])->assertOk();
        $path = $submission->fresh()->evidence_path;
        Storage::disk('private_media')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        Storage::disk('private_media')->assertMissing('evidence/task.mp4');
        $this->assertSame(PrivateMedia::url($path), $response->json('evidence_url'));
        $this->assertArrayNotHasKey('evidence_path', $submission->fresh()->toArray());
    }

    public function test_migration_is_dry_by_default_verified_and_repeatable(): void
    {
        Storage::disk('private_media')->delete('avatars/kid.jpg');
        Storage::disk('public')->put('avatars/kid.jpg', 'photo');
        Storage::disk('public')->put('evidence/orphan.png', 'old orphan');
        $this->artisan('media:privatize')->assertSuccessful();
        Storage::disk('public')->assertExists('avatars/kid.jpg');
        Storage::disk('private_media')->assertMissing('avatars/kid.jpg');
        $this->artisan('media:privatize --apply')->assertSuccessful();
        $this->assertSame('photo', Storage::disk('private_media')->get('avatars/kid.jpg'));
        Storage::disk('public')->assertMissing(['avatars/kid.jpg', 'evidence/orphan.png']);
        $this->assertSame('avatars/kid.jpg', $this->kid->fresh()->avatar_path);
        $this->artisan('media:privatize --apply')->assertSuccessful();
    }

    public function test_migration_preserves_originals_on_conflict_or_missing_reference(): void
    {
        Storage::disk('public')->put('avatars/kid.jpg', 'conflicting copy');
        $this->artisan('media:privatize --apply')->assertFailed();
        $this->assertSame('conflicting copy', Storage::disk('public')->get('avatars/kid.jpg'));
        $this->assertSame('private photo', Storage::disk('private_media')->get('avatars/kid.jpg'));
        Storage::disk('public')->delete('avatars/kid.jpg');
        Storage::disk('private_media')->delete('avatars/kid.jpg');
        Storage::disk('public')->put('evidence/untouched.png', 'keep me');
        $this->artisan('media:privatize --apply')->assertFailed();
        Storage::disk('public')->assertExists('evidence/untouched.png');
    }

    public function test_video_ranges_still_require_authorization(): void
    {
        $submission = $this->submission();
        Storage::disk('private_media')->put('evidence/task.mp4', '0123456789');
        $this->withHeader('Range', 'bytes=0-3')->getJson($submission->evidence_url)->assertUnauthorized();
        $this->actingAs($this->parent)->withHeader('Range', 'bytes=0-3')
            ->get($submission->evidence_url)->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-3/10');
        $this->actingAs($this->outsider)->withHeader('Range', 'bytes=0-3')->get($submission->evidence_url)->assertNotFound();
    }

    public function test_private_file_symlinks_cannot_expose_other_files(): void
    {
        $disk = Storage::disk('private_media');
        $disk->delete('avatars/kid.jpg');
        symlink(base_path('composer.json'), $disk->path('avatars/kid.jpg'));
        try {
            $this->actingAs($this->parent)->get(AvatarManager::url('avatars/kid.jpg'))->assertNotFound();
            $this->artisan('media:privatize --apply')->assertFailed();
        } finally {
            unlink($disk->path('avatars/kid.jpg'));
        }
    }

    private function submission(): Submission
    {
        $goal = Goal::create(['family_id' => $this->kid->family_id, 'child_id' => $this->kid->id, 'title' => 'Private goal', 'created_by' => $this->parent->id]);
        $occurrence = GoalOccurrence::create(['goal_id' => $goal->id, 'due_date' => today(), 'status' => 'pending']);

        return Submission::create(['goal_occurrence_id' => $occurrence->id, 'child_id' => $this->kid->id, 'evidence_path' => 'evidence/task.mp4']);
    }
}
