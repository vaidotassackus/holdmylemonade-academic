<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A photo as proof of a finished goal: attached by the kid in the native
 * app, private to the family, gone when the goal is reopened or deleted.
 */
class NativeGoalProofTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    private User $sibling;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private_media');

        $this->family = Family::query()->create(['name' => 'Proof Family']);
        $this->parent = User::factory()->create(['role' => 'parent', 'family_id' => $this->family->id, 'onboarding_completed_at' => now()]);
        $this->kid = User::factory()->create(['role' => 'kid', 'family_id' => $this->family->id, 'username' => 'proof-kid']);
        $this->sibling = User::factory()->create(['role' => 'kid', 'family_id' => $this->family->id, 'username' => 'proof-sibling']);
    }

    private function goal(string $status = Goal::STATUS_COMPLETED): Goal
    {
        return Goal::query()->create([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'created_by' => $this->parent->id,
            'title' => 'Tidy the desk',
            'target_lemo' => 3,
            'progress_lemo' => $status === Goal::STATUS_COMPLETED ? 3 : 0,
            'status' => $status,
            'completed_at' => $status === Goal::STATUS_COMPLETED ? now() : null,
        ]);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('desk.jpg', 600, 400);
    }

    public function test_a_kid_attaches_a_photo_to_a_finished_goal(): void
    {
        $goal = $this->goal();
        Sanctum::actingAs($this->kid);

        $url = $this->post("/api/v1/goals/{$goal->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])
            ->assertOk()
            ->json('proof_url');

        $this->assertStringContainsString('/family-media/evidence/', $url);
        $path = $goal->fresh()->getRawOriginal('proof_path');
        Storage::disk('private_media')->assertExists($path);

        // The goal's JSON carries the URL and never the path.
        $listed = collect($this->getJson('/api/v1/goals?paginate=1&tab=completed')->assertOk()->json('data'))->firstWhere('id', $goal->id);
        $this->assertSame($url, $listed['proof_url']);
        $this->assertArrayNotHasKey('proof_path', $listed);

        // A new photo replaces the old file.
        $this->post("/api/v1/goals/{$goal->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('private_media')->assertMissing($path);
        $this->assertNotSame($path, $goal->fresh()->getRawOriginal('proof_path'));
    }

    public function test_the_photo_is_seen_by_the_kid_and_the_parents_only(): void
    {
        $goal = $this->goal();
        Sanctum::actingAs($this->kid);
        $url = $this->post("/api/v1/goals/{$goal->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])->json('proof_url');
        $mediaPath = parse_url($url, PHP_URL_PATH);

        $outsiderFamily = Family::query()->create(['name' => 'Other Family']);
        $outsider = User::factory()->create(['role' => 'parent', 'family_id' => $outsiderFamily->id]);

        foreach ([[$this->kid, 200], [$this->parent, 200], [$this->sibling, 404], [$outsider, 404]] as [$viewer, $status]) {
            $this->app['auth']->forgetGuards();
            $this->app['auth']->shouldUse('web');
            $this->withToken($viewer->createToken('test')->plainTextToken)
                ->get($mediaPath)
                ->assertStatus($status);
        }

        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->withHeaders(['Authorization' => ''])->get($mediaPath)->assertStatus(401);
    }

    public function test_only_the_goals_kid_or_a_parent_of_the_family_changes_the_photo(): void
    {
        $goal = $this->goal();

        Sanctum::actingAs($this->sibling);
        $this->post("/api/v1/goals/{$goal->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertForbidden();

        $outsiderFamily = Family::query()->create(['name' => 'Other Family']);
        Sanctum::actingAs(User::factory()->create(['role' => 'parent', 'family_id' => $outsiderFamily->id]));
        $this->post("/api/v1/goals/{$goal->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertForbidden();
        $this->deleteJson("/api/v1/goals/{$goal->id}/proof")->assertForbidden();

        Sanctum::actingAs($this->parent);
        $this->post("/api/v1/goals/{$goal->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertOk();
        $path = $goal->fresh()->getRawOriginal('proof_path');

        $this->deleteJson("/api/v1/goals/{$goal->id}/proof")->assertOk()->assertJsonPath('proof_url', null);
        Storage::disk('private_media')->assertMissing($path);
        $this->assertNull($goal->fresh()->getRawOriginal('proof_path'));
    }

    public function test_a_goal_that_is_not_done_takes_no_photo_and_not_any_file(): void
    {
        $open = $this->goal(Goal::STATUS_ACTIVE);
        Sanctum::actingAs($this->kid);

        $this->post("/api/v1/goals/{$open->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertStatus(409);

        $done = $this->goal();
        $this->post("/api/v1/goals/{$done->id}/proof", ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertNull($done->fresh()->getRawOriginal('proof_path'));
    }

    public function test_reopening_or_deleting_the_goal_removes_the_photo(): void
    {
        $goal = $this->goal();
        Sanctum::actingAs($this->kid);
        $this->post("/api/v1/goals/{$goal->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertOk();
        $path = $goal->fresh()->getRawOriginal('proof_path');

        Sanctum::actingAs($this->parent);
        $this->postJson("/api/v1/goals/{$goal->id}/reopen")->assertOk()->assertJsonPath('goal.proof_url', null);
        Storage::disk('private_media')->assertMissing($path);

        $second = $this->goal();
        Sanctum::actingAs($this->kid);
        $this->post("/api/v1/goals/{$second->id}/proof", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertOk();
        $secondPath = $second->fresh()->getRawOriginal('proof_path');

        // However a goal goes (the API has several ways), its file goes too.
        $second->fresh()->delete();
        Storage::disk('private_media')->assertMissing($secondPath);
    }
}
