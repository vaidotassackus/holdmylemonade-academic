<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\Goal;
use App\Models\User;
use App\Notifications\AdultInvitationNotification;
use App\Support\WebTranslations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Weekly challenges, family insights and the family's adults as token
 * routes for the native app. Each one shares its data with the web page.
 */
class NativeChallengesInsightsAdultsTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::query()->create(['name' => 'Challenge Family']);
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
            'username' => 'challenge-kid',
        ]);
    }

    private function makePremium(): void
    {
        $this->family->premiumSubscriptions()->create([
            'provider' => 'demo',
            'status' => 'active',
        ]);
    }

    private function finishedGoal(): Goal
    {
        return Goal::query()->create([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'created_by' => $this->parent->id,
            'title' => 'Feed the cat',
            'target_lemo' => 4,
            'progress_lemo' => 4,
            'status' => Goal::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);
    }

    private function secondParent(): User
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

        return $second;
    }

    public function test_challenges_say_so_without_premium(): void
    {
        Sanctum::actingAs($this->kid);

        $this->getJson('/api/v1/challenges')
            ->assertOk()
            ->assertJsonPath('is_premium', false)
            ->assertJsonCount(0, 'challenges');
    }

    public function test_kid_sees_this_weeks_three_challenges(): void
    {
        $this->makePremium();
        $this->finishedGoal();
        Sanctum::actingAs($this->kid);

        $response = $this->getJson('/api/v1/challenges')
            ->assertOk()
            ->assertJsonPath('is_premium', true)
            ->assertJsonPath('can_edit_reward', false)
            ->assertJsonPath('kids_count', 1)
            ->assertJsonCount(3, 'challenges')
            ->assertJsonPath('challenges.0.type', 'team_sprint')
            ->assertJsonPath('challenges.0.progress_count', 1)
            ->assertJsonPath('challenges.0.members.0.name', $this->kid->name)
            ->assertJsonCount(7, 'challenges.0.members.0.days');

        $this->assertSame(
            ['team_sprint', 'weekly_streak', 'weekend_boost'],
            collect($response->json('challenges'))->pluck('type')->all(),
        );
    }

    public function test_parent_changes_the_challenge_reward(): void
    {
        $this->makePremium();
        Sanctum::actingAs($this->parent);

        $this->putJson('/api/v1/challenges/reward', ['reward_per_kid' => 25])
            ->assertOk()
            ->assertJsonPath('reward_per_kid', 25)
            ->assertJsonPath('can_edit_reward', true)
            ->assertJsonPath('challenges.2.reward_per_kid', 25);
    }

    public function test_only_parents_of_a_premium_family_change_the_reward(): void
    {
        Sanctum::actingAs($this->parent);
        $this->putJson('/api/v1/challenges/reward', ['reward_per_kid' => 25])->assertForbidden();

        $this->makePremium();
        Sanctum::actingAs($this->kid);
        $this->putJson('/api/v1/challenges/reward', ['reward_per_kid' => 25])->assertForbidden();
    }

    public function test_parent_reads_insights_with_nudges_as_sentences(): void
    {
        $this->makePremium();
        $this->finishedGoal();
        Sanctum::actingAs($this->parent);

        $response = $this->getJson('/api/v1/insights', ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('is_premium', true)
            ->assertJsonPath('summary.goals_completed', 1)
            ->assertJsonPath('summary.completion_rate', 100)
            ->assertJsonPath('kids.0.name', $this->kid->name)
            ->assertJsonCount(6, 'trend')
            ->assertJsonStructure(['trend' => [['label', 'week_start', 'count', 'segments']], 'stagnant_goals']);

        $nudges = $response->json('nudges');
        $this->assertNotEmpty($nudges);
        foreach ($nudges as $nudge) {
            $this->assertNotSame('', $nudge['text']);
            $this->assertStringNotContainsString('insights.nudges', $nudge['text']);
            $this->assertStringNotContainsString('{', $nudge['text']);
        }
    }

    public function test_insights_without_premium_and_for_kids(): void
    {
        Sanctum::actingAs($this->parent);
        $this->getJson('/api/v1/insights')
            ->assertOk()
            ->assertJsonPath('is_premium', false)
            ->assertJsonPath('summary.goals_total', 0);

        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/insights')->assertForbidden();
    }

    public function test_dashboard_gives_the_weekly_insight_as_ready_sentences(): void
    {
        // The weekly insight shows for the first 48 hours of a week.
        $this->travelTo(now()->startOfWeek()->addHours(10));

        Goal::query()->create([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'created_by' => $this->kid->id,
            'title' => 'Learn a song',
            'target_lemo' => 5,
            'status' => 'pending',
        ]);
        Sanctum::actingAs($this->parent);

        $insight = $this->getJson('/api/v1/dashboard?fresh=1', ['X-HML-Client' => 'HoldMyLemonadeNative/ios', 'Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('weekly_insight.type', 'approval_bottleneck')
            ->assertJsonPath('weekly_insight.cta_type', 'review_pending_goal')
            ->json('weekly_insight');

        $this->assertSame('A quick approval can unblock the week', $insight['text']['title']);
        $this->assertSame('1 items are waiting for your answer right now.', $insight['text']['body']);
        $this->assertSame('Review pending goal', $insight['text']['cta']);
        $this->assertNotSame('', $insight['text']['status']);

        // The same card in Lithuanian, from the same cached summary.
        $lithuanian = $this->getJson('/api/v1/dashboard', ['X-HML-Client' => 'HoldMyLemonadeNative/ios', 'Accept-Language' => 'lt'])
            ->assertOk()
            ->assertJsonPath('weekly_insight.type', 'approval_bottleneck')
            ->json('weekly_insight.text.title');

        $this->assertSame(WebTranslations::text('dashboard.weeklyInsight.approvalBottleneckTitle', [], 'lt'), $lithuanian);
        $this->assertNotSame($insight['text']['title'], $lithuanian);
    }

    public function test_primary_parent_invites_edits_and_removes_an_adult(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->parent);

        $this->getJson('/api/v1/family/adults')
            ->assertOk()
            ->assertJsonPath('canManage', true)
            ->assertJsonCount(1, 'adults')
            ->assertJsonPath('adults.0.is_primary', true);

        $this->postJson('/api/v1/family/adults', [
            'name' => 'Tomas',
            'email' => 'Tomas@Example.com',
            'role_in_family' => 'father',
        ])->assertOk()->assertJsonCount(2, 'adults');

        $invited = User::query()->where('email', 'tomas@example.com')->firstOrFail();
        $this->assertSame($this->family->id, (int) $invited->family_id);
        Notification::assertSentTo($invited, AdultInvitationNotification::class);

        $this->putJson("/api/v1/family/adults/{$invited->id}", [
            'name' => 'Tomas K.',
            'email' => 'tomas@example.com',
            'role_in_family' => 'guardian',
        ])->assertOk();
        $this->assertDatabaseHas('family_members', ['user_id' => $invited->id, 'role_in_family' => 'guardian']);

        $this->deleteJson("/api/v1/family/adults/{$invited->id}")
            ->assertOk()
            ->assertJsonCount(1, 'adults');
        $this->assertDatabaseMissing('users', ['id' => $invited->id]);
    }

    public function test_only_the_primary_parent_manages_adults(): void
    {
        $second = $this->secondParent();
        Sanctum::actingAs($second);

        $this->getJson('/api/v1/family/adults')
            ->assertOk()
            ->assertJsonPath('canManage', false)
            ->assertJsonCount(2, 'adults');

        $this->postJson('/api/v1/family/adults', [
            'name' => 'Ona',
            'email' => 'ona@example.com',
            'role_in_family' => 'other',
        ])->assertForbidden();
        $this->deleteJson("/api/v1/family/adults/{$this->parent->id}")->assertForbidden();

        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/family/adults')->assertForbidden();
    }

    public function test_the_primary_parent_cannot_remove_themself_or_another_family(): void
    {
        Sanctum::actingAs($this->parent);
        $this->deleteJson("/api/v1/family/adults/{$this->parent->id}")->assertStatus(422);

        $otherFamily = Family::query()->create(['name' => 'Other Family']);
        $stranger = User::factory()->create(['role' => 'parent', 'family_id' => $otherFamily->id]);
        $this->deleteJson("/api/v1/family/adults/{$stranger->id}")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $stranger->id]);
    }
}
