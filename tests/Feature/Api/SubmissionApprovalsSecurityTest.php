<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\Goal;
use App\Models\GoalOccurrence;
use App\Models\Submission;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubmissionApprovalsSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_a_parent_from_the_same_family_can_approve_a_submission(): void
    {
        [$family, $parent, $kid, $submission] = $this->submissionFixture('Family A');
        [, $otherParent] = $this->submissionFixture('Family B');

        Sanctum::actingAs($kid);
        $this->postJson("/api/v1/submissions/{$submission->id}/approve")
            ->assertForbidden();

        Sanctum::actingAs($otherParent);
        $this->postJson("/api/v1/submissions/{$submission->id}/approve")
            ->assertForbidden();

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'status' => 'submitted',
        ]);
        $this->assertSame(0, WalletTransaction::query()->where('user_id', $kid->id)->count());
        $this->assertSame($family->id, $parent->family_id);
    }

    public function test_approval_is_atomic_bounded_and_idempotent(): void
    {
        [, $parent, $kid, $submission] = $this->submissionFixture('Approval Family');

        Sanctum::actingAs($parent);

        $this->postJson("/api/v1/submissions/{$submission->id}/approve", ['points' => 25])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'awarded' => 25,
                'already_approved' => false,
            ]);

        $this->postJson("/api/v1/submissions/{$submission->id}/approve", ['points' => 50])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'awarded' => 25,
                'already_approved' => true,
            ]);

        $this->assertDatabaseHas('submissions', [
            'id' => $submission->id,
            'status' => 'approved',
            'approved_by' => $parent->id,
        ]);
        $this->assertDatabaseHas('goal_occurrences', [
            'id' => $submission->goal_occurrence_id,
            'status' => 'approved',
            'points_awarded' => 25,
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'submission_id' => $submission->id,
            'user_id' => $kid->id,
            'amount' => 25,
        ]);
        $this->assertSame(1, WalletTransaction::query()->where('submission_id', $submission->id)->count());
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('family_growth_events')
            ->where('event', 'goal_completed')->where('subject_type', 'goaloccurrence')
            ->where('subject_id', $submission->goal_occurrence_id)->count());

        $otherSubmission = $this->newSubmissionFor($kid, $parent->family_id);
        $this->postJson("/api/v1/submissions/{$otherSubmission->id}/approve", ['points' => 100_001])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('points');
        $this->assertSame('submitted', $otherSubmission->fresh()->status);
    }

    private function submissionFixture(string $familyName): array
    {
        $family = Family::query()->create(['name' => $familyName]);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        return [$family, $parent, $kid, $this->newSubmissionFor($kid, $family->id)];
    }

    private function newSubmissionFor(User $kid, int $familyId): Submission
    {
        $goal = Goal::query()->create([
            'family_id' => $familyId,
            'child_id' => $kid->id,
            'title' => 'Submitted goal',
            'target_lemo' => 10,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $kid->id,
        ]);
        $goal->forceFill(['base_points' => 10])->save();

        $occurrence = GoalOccurrence::query()->create([
            'goal_id' => $goal->id,
            'due_date' => now()->toDateString(),
            'status' => 'submitted',
        ]);

        return Submission::query()->create([
            'goal_occurrence_id' => $occurrence->id,
            'child_id' => $kid->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
    }
}
