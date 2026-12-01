<?php

namespace Tests\Feature\Api;

use App\Models\Award;
use App\Models\AwardSuggestion;
use App\Models\AwardTemplate;
use App\Models\Family;
use App\Models\GoalTemplate;
use App\Models\InfinityAward;
use App\Models\ScheduledGoal;
use App\Models\User;
use App\Services\ScheduledGoalSchedule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The web's reward and goal extras (edit, ideas, templates, wish list,
 * infinity rewards, routines) as token endpoints for the native app.
 */
class NativeRewardsAndGoalsExtrasTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::query()->create(['name' => 'Extras Family']);
        $this->parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
            'onboarding_completed_at' => now(),
        ]);
        $this->kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $this->family->id,
            'username' => 'extras-kid',
        ]);
    }

    private function makePremium(): void
    {
        $this->family->premiumSubscriptions()->create([
            'provider' => 'demo',
            'status' => 'active',
        ]);
    }

    private function otherFamilyKid(): User
    {
        $other = Family::query()->create(['name' => 'Other Family']);

        return User::factory()->create(['role' => 'kid', 'family_id' => $other->id]);
    }

    public function test_parent_edits_a_reward_and_its_recipients(): void
    {
        $award = Award::query()->create([
            'family_id' => $this->family->id,
            'created_by' => $this->parent->id,
            'title' => 'Movie night',
            'price_lemo' => 20,
        ]);
        Sanctum::actingAs($this->parent);

        $this->putJson("/api/v1/awards/{$award->id}", [
            'title' => 'Movie night with popcorn',
            'description' => 'You pick the film',
            'price_lemo' => 25,
            'child_ids' => [$this->kid->id],
        ])
            ->assertOk()
            ->assertJsonPath('title', 'Movie night with popcorn')
            ->assertJsonPath('price_lemo', 25)
            ->assertJsonPath('recipients.0.id', $this->kid->id);
    }

    public function test_kid_cannot_edit_a_reward(): void
    {
        $award = Award::query()->create([
            'family_id' => $this->family->id,
            'created_by' => $this->parent->id,
            'title' => 'Ice cream',
            'price_lemo' => 10,
        ]);
        Sanctum::actingAs($this->kid);

        $this->putJson("/api/v1/awards/{$award->id}", ['title' => 'Free', 'price_lemo' => 1])
            ->assertForbidden();
    }

    public function test_infinity_rewards_need_premium(): void
    {
        $award = Award::query()->create([
            'family_id' => $this->family->id,
            'created_by' => $this->parent->id,
            'title' => 'Extra screen time',
            'price_lemo' => 10,
        ]);
        Sanctum::actingAs($this->parent);

        $this->putJson("/api/v1/awards/{$award->id}", [
            'title' => 'Extra screen time',
            'price_lemo' => 10,
            'recurring' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('recurring');

        $this->makePremium();

        $this->putJson("/api/v1/awards/{$award->id}", [
            'title' => 'Extra screen time',
            'price_lemo' => 10,
            'recurring' => true,
        ])->assertOk();

        $infinity = InfinityAward::query()->sole();
        $this->assertTrue($infinity->is_active);
        $this->assertSame($infinity->id, $award->fresh()->infinity_award_id);

        $this->putJson("/api/v1/awards/{$award->id}", [
            'title' => 'Extra screen time',
            'price_lemo' => 10,
            'recurring' => false,
        ])->assertOk();

        $this->assertFalse($infinity->fresh()->is_active);
        $this->assertNull($award->fresh()->infinity_award_id);
    }

    public function test_ideas_follow_the_app_language(): void
    {
        Sanctum::actingAs($this->parent);
        $native = ['X-HML-Client' => 'HoldMyLemonadeNative/ios', 'Accept-Language' => 'lt-LT'];

        $goals = $this->getJson('/api/v1/ideas/goals', $native)
            ->assertOk()
            ->assertJsonPath('locale', 'lt')
            ->json('categories');
        $this->assertNotEmpty($goals);
        $this->assertSame('Mokymasis', $goals[0]['label']);
        $this->assertGreaterThan(0, $goals[0]['ideas'][0]['lemo']);
        $this->assertArrayNotHasKey('emoji', $goals[0]);

        $this->getJson('/api/v1/ideas/awards', ['X-HML-Client' => 'HoldMyLemonadeNative/ios', 'Accept-Language' => 'de'])
            ->assertOk()
            ->assertJsonPath('locale', 'de')
            ->assertJsonStructure(['categories' => [['id', 'label', 'ideas' => [['title', 'description', 'lemo']]]]]);

        foreach (['en', 'lt', 'de'] as $language) {
            $text = $this->getJson('/api/v1/ideas/awards', ['X-HML-Client' => 'HoldMyLemonadeNative/ios', 'Accept-Language' => $language])
                ->getContent();
            $decoded = json_encode(json_decode($text, true), JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString("\u{2014}", $decoded);
            $this->assertStringNotContainsString("\u{2013}", $decoded);
            $this->assertStringNotContainsString(' -- ', $decoded);
        }
    }

    public function test_parent_manages_reward_templates_of_their_own_family_only(): void
    {
        Sanctum::actingAs($this->parent);

        $id = $this->postJson('/api/v1/award-templates', ['title' => 'Pizza night', 'price_lemo' => 30])
            ->assertCreated()
            ->json('id');

        $this->getJson('/api/v1/award-templates')->assertOk()->assertJsonPath('0.title', 'Pizza night');
        $this->putJson("/api/v1/award-templates/{$id}", ['title' => 'Pizza Friday', 'price_lemo' => 35])
            ->assertOk()
            ->assertJsonPath('price_lemo', 35);

        $foreign = AwardTemplate::query()->create([
            'family_id' => Family::query()->create(['name' => 'Elsewhere'])->id,
            'title' => 'Not yours',
            'price_lemo' => 5,
        ]);
        $this->deleteJson("/api/v1/award-templates/{$foreign->id}")->assertForbidden();
        $this->deleteJson("/api/v1/award-templates/{$id}")->assertOk();
        $this->assertDatabaseCount('award_templates', 1);

        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/award-templates')->assertForbidden();
    }

    public function test_goal_templates_include_global_ones_and_cannot_delete_them(): void
    {
        $global = GoalTemplate::query()->create([
            'family_id' => null,
            'created_by' => $this->parent->id,
            'title' => 'Read for 20 minutes',
            'target_lemo' => 3,
            'is_shared' => true,
        ]);
        Sanctum::actingAs($this->parent);

        $id = $this->postJson('/api/v1/goal-templates', ['title' => 'Tidy the room', 'target_lemo' => 4])
            ->assertCreated()
            ->json('template.id');

        $titles = collect($this->getJson('/api/v1/goal-templates')->assertOk()->json())->pluck('title');
        $this->assertEqualsCanonicalizing(['Read for 20 minutes', 'Tidy the room'], $titles->all());

        $this->deleteJson("/api/v1/goal-templates/{$global->id}")->assertForbidden();
        $this->deleteJson("/api/v1/goal-templates/{$id}")->assertOk();
    }

    public function test_kid_wishes_for_a_reward_and_the_parent_approves_it(): void
    {
        Sanctum::actingAs($this->kid);
        $id = $this->postJson('/api/v1/award-suggestions', ['title' => 'Trampoline park', 'price_lemo' => 60])
            ->assertCreated()
            ->json('id');
        $this->getJson('/api/v1/award-suggestions/mine')->assertOk()->assertJsonPath('0.status', 'pending');
        $this->getJson('/api/v1/award-suggestions')->assertForbidden();

        Sanctum::actingAs($this->parent);
        $this->getJson('/api/v1/award-suggestions')
            ->assertOk()
            ->assertJsonPath('0.child.id', $this->kid->id);

        $this->postJson("/api/v1/award-suggestions/{$id}/approve")
            ->assertOk()
            ->assertJsonPath('suggestion.status', 'approved')
            ->assertJsonPath('award.recipients.0.id', $this->kid->id);

        $this->postJson("/api/v1/award-suggestions/{$id}/approve")->assertUnprocessable();
    }

    public function test_parent_declines_a_wish_with_a_reason(): void
    {
        $suggestion = AwardSuggestion::query()->create([
            'family_id' => $this->family->id,
            'child_id' => $this->kid->id,
            'title' => 'New phone',
            'price_lemo' => 500,
            'status' => 'pending',
        ]);
        Sanctum::actingAs($this->parent);

        $this->postJson("/api/v1/award-suggestions/{$suggestion->id}/reject", [
            'rejection_reason_code' => 'talk_together',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'rejected')
            ->assertJsonPath('rejection_reason_code', 'talk_together');
    }

    public function test_routines_need_premium(): void
    {
        Sanctum::actingAs($this->parent);

        $this->getJson('/api/v1/scheduled-goals')->assertForbidden();
        $this->postJson('/api/v1/scheduled-goals', [
            'title' => 'Feed the cat',
            'target_lemo' => 2,
            'frequency' => 'daily',
        ])->assertForbidden();
    }

    public function test_parent_creates_pauses_and_deletes_a_routine(): void
    {
        $this->makePremium();
        Sanctum::actingAs($this->parent);

        $routine = $this->postJson('/api/v1/scheduled-goals', [
            'title' => 'Feed the cat',
            'target_lemo' => 2,
            'frequency' => 'weekly',
            'day_of_week' => 2,
            'day_of_month' => 15,
            'child_id' => $this->kid->id,
        ])
            ->assertCreated()
            ->assertJsonPath('data.child_name', $this->kid->name)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.day_of_month', null)
            ->json('data');

        $this->assertSame(
            ScheduledGoalSchedule::nextDate('weekly', 2, null)->format('Y-m-d'),
            $routine['next_generation_date'],
        );

        $this->putJson("/api/v1/scheduled-goals/{$routine['id']}", [
            'title' => 'Feed the cat',
            'target_lemo' => 3,
            'frequency' => 'weekly',
            'day_of_week' => 2,
            'child_id' => null,
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.child_id', null)
            ->assertJsonPath('data.target_lemo', 3);

        $this->getJson('/api/v1/scheduled-goals')->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson("/api/v1/scheduled-goals/{$routine['id']}")->assertNoContent();
        $this->assertDatabaseCount('scheduled_goals', 0);
    }

    public function test_a_routine_cannot_target_another_familys_kid(): void
    {
        $this->makePremium();
        Sanctum::actingAs($this->parent);

        $this->postJson('/api/v1/scheduled-goals', [
            'title' => 'Not my kid',
            'target_lemo' => 2,
            'frequency' => 'daily',
            'child_id' => $this->otherFamilyKid()->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('child_id');
    }

    public function test_parent_cannot_touch_another_familys_routine(): void
    {
        $this->makePremium();
        $other = Family::query()->create(['name' => 'Other']);
        $otherParent = User::factory()->create(['role' => 'parent', 'family_id' => $other->id]);
        $routine = ScheduledGoal::query()->create([
            'family_id' => $other->id,
            'user_id' => $otherParent->id,
            'title' => 'Theirs',
            'target_lemo' => 1,
            'frequency' => 'daily',
            'is_active' => true,
        ]);
        Sanctum::actingAs($this->parent);

        $this->deleteJson("/api/v1/scheduled-goals/{$routine->id}")->assertForbidden();
        $this->assertDatabaseCount('scheduled_goals', 1);
    }

    public function test_next_dates_follow_the_web_form(): void
    {
        $wednesday = Carbon::parse('2026-11-04');

        $this->assertSame('2026-11-05', ScheduledGoalSchedule::nextDate('daily', null, null, $wednesday)->toDateString());
        // 0 = Monday.
        $this->assertSame('2026-11-09', ScheduledGoalSchedule::nextDate('weekly', 0, null, $wednesday)->toDateString());
        // The same weekday means next week, not today.
        $this->assertSame('2026-11-11', ScheduledGoalSchedule::nextDate('weekly', 2, null, $wednesday)->toDateString());
        // 7 = the next weekday: Friday goes to Monday.
        $this->assertSame('2026-11-09', ScheduledGoalSchedule::nextDate('weekly', 7, null, Carbon::parse('2026-11-06'))->toDateString());
        $this->assertSame('2026-12-15', ScheduledGoalSchedule::nextDate('monthly', null, 15, $wednesday)->toDateString());
        // 31 in a 28-day month lands on its last day.
        $this->assertSame('2027-02-28', ScheduledGoalSchedule::nextDate('monthly', null, 31, Carbon::parse('2027-01-31'))->toDateString());
    }
}
