<?php

namespace Tests\Feature\Awards;

use App\Models\Family;
use App\Models\User;
use App\Notifications\AwardSuggestedToParents;
use App\Services\FirebasePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Tests\TestCase;

class AwardSuggestionFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_kid_can_suggest_award_and_parent_can_approve_it(): void
    {
        Notification::fake();

        $family = Family::query()->create(['name' => 'Suggestion Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);
        $sibling = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $this->mock(FirebasePushService::class, function (MockInterface $mock) use ($parent, $kid): void {
            $mock->shouldReceive('sendAwardSuggestedToParent')
                ->once()
                ->withArgs(function (User $notifiedParent, $suggestion, User $child) use ($parent, $kid): bool {
                    return $notifiedParent->is($parent)
                        && $child->is($kid)
                        && $suggestion->title === 'Movie night';
                });
        });

        $createResponse = $this->actingAs($kid)->postJson('/awards/suggestions-web', [
            'title' => 'Movie night',
            'description' => 'Pick a family movie and snacks',
            'price_lemo' => 12,
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('title', 'Movie night');

        $suggestionId = (int) $createResponse->json('id');

        $this->assertDatabaseHas('award_suggestions', [
            'id' => $suggestionId,
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Movie night',
            'price_lemo' => 12,
            'status' => 'pending',
        ]);

        Notification::assertSentTo(
            [$parent],
            AwardSuggestedToParents::class,
            fn (AwardSuggestedToParents $notification): bool => $notification->child->is($kid)
                && $notification->awardTitle === 'Movie night'
        );

        $this->actingAs($parent)
            ->getJson('/awards/suggestions-family-web')
            ->assertOk()
            ->assertJsonCount(1);

        $approveResponse = $this->actingAs($parent)
            ->postJson("/awards/suggestions/{$suggestionId}/approve-web");

        $approveResponse->assertOk()
            ->assertJsonPath('suggestion.status', 'approved')
            ->assertJsonPath('award.title', 'Movie night')
            ->assertJsonPath('award.price_lemo', 12);

        $this->assertDatabaseHas('award_suggestions', [
            'id' => $suggestionId,
            'status' => 'approved',
        ]);

        $this->assertDatabaseHas('awards', [
            'family_id' => $family->id,
            'title' => 'Movie night',
            'price_lemo' => 12,
            'created_by' => $parent->id,
        ]);
        $this->assertDatabaseHas('award_recipients', [
            'award_id' => (int) $approveResponse->json('award.id'),
            'child_id' => $kid->id,
        ]);

        $this->actingAs($kid)
            ->getJson('/awards/shop-web')
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Movie night',
                'price_lemo' => 12,
            ]);

        $this->actingAs($sibling)
            ->getJson('/awards/shop-web')
            ->assertOk()
            ->assertJsonCount(0, 'awards');
    }

    public function test_suggestion_can_be_rejected_and_cannot_be_approved_by_other_family_parent(): void
    {
        $familyA = Family::query()->create(['name' => 'Family A']);
        $familyB = Family::query()->create(['name' => 'Family B']);

        $parentA = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyA->id,
            'onboarding_completed_at' => now(),
        ]);

        $parentB = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyB->id,
            'onboarding_completed_at' => now(),
        ]);

        $kidA = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyA->id,
            'onboarding_completed_at' => now(),
        ]);

        $createResponse = $this->actingAs($kidA)->postJson('/awards/suggestions-web', [
            'title' => 'Ice cream',
            'description' => null,
            'price_lemo' => 8,
        ])->assertCreated();

        $suggestionId = (int) $createResponse->json('id');

        $this->actingAs($parentB)
            ->postJson("/awards/suggestions/{$suggestionId}/approve-web")
            ->assertForbidden();

        $this->actingAs($parentA)
            ->postJson("/awards/suggestions/{$suggestionId}/reject-web", [
                'rejection_reason_code' => 'custom',
                'rejection_reason' => 'Let us choose it together this weekend.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('rejection_reason_code', 'custom')
            ->assertJsonPath('rejection_reason', 'Let us choose it together this weekend.');

        $this->assertDatabaseHas('award_suggestions', [
            'id' => $suggestionId,
            'status' => 'rejected',
            'rejection_reason_code' => 'custom',
            'rejection_reason' => 'Let us choose it together this weekend.',
        ]);

        $activity = collect($this->actingAs($kidA)
            ->getJson('/activity-feed')
            ->assertOk()
            ->json('activities'))
            ->firstWhere('type', 'award_suggestion_rejected');

        $this->assertNotNull($activity);
        $this->assertNotEmpty($activity['id'] ?? null);
        $this->assertSame($suggestionId, data_get($activity, 'data.suggestion_id'));
        $this->assertSame('custom', data_get($activity, 'data.rejection_reason_code'));

        $this->assertDatabaseMissing('awards', [
            'family_id' => $familyA->id,
            'title' => 'Ice cream',
            'price_lemo' => 8,
        ]);

        $this->actingAs($parentA)
            ->postJson("/awards/suggestions/{$suggestionId}/approve-web")
            ->assertStatus(422);
    }
}
