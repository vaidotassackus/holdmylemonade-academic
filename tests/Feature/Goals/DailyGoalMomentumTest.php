<?php

namespace Tests\Feature\Goals;

use App\Models\AchievementBadge;
use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Services\FirebasePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DailyGoalMomentumTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_third_distinct_goal_in_local_day_unlocks_badge_and_daily_celebration(): void
    {
        $this->travelTo(Carbon::parse('2026-08-24 22:30:00', 'UTC'));
        [$parent, $kid] = $this->familyUsers(pushEnabled: false);
        $goals = $this->activeGoals($parent, $kid, 4);

        $this->actingAs($kid)
            ->postJson("/goals/{$goals[0]->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('daily_momentum', null);

        $this->actingAs($kid)
            ->postJson("/goals/{$goals[1]->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('daily_momentum', null);

        $third = $this->actingAs($kid)
            ->postJson("/goals/{$goals[2]->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('daily_momentum.reached', true)
            ->assertJsonPath('daily_momentum.goals_completed', 3)
            ->assertJsonPath('daily_momentum.child_name', $kid->name)
            ->assertJsonPath('daily_momentum.badge_earned', true);

        $this->assertTrue(collect($third->json('new_badges.achievement'))
            ->contains('badge_type', AchievementBadge::TYPE_UNSTOPPABLE));
        $daily = DailyCompletion::query()->where('user_id', $kid->id)->firstOrFail();
        $this->assertSame('2026-08-24', $daily->completion_date->toDateString());
        $this->assertSame(3, $daily->goals_completed);
        $this->assertDatabaseHas('achievement_badges', [
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_UNSTOPPABLE,
            'badge_tier' => 1,
            'threshold' => 3,
        ]);

        $this->actingAs($kid)
            ->postJson("/goals/{$goals[3]->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('daily_momentum', null);

        $this->travel(1)->days();
        $tomorrowGoals = $this->activeGoals($parent, $kid, 3);
        foreach (array_slice($tomorrowGoals, 0, 2) as $goal) {
            $this->actingAs($kid)->postJson("/goals/{$goal->id}/complete-web")->assertOk();
        }

        $this->actingAs($kid)
            ->postJson("/goals/{$tomorrowGoals[2]->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('daily_momentum.reached', true)
            ->assertJsonPath('daily_momentum.badge_earned', false);

        $this->assertDatabaseCount('achievement_badges', 3);
        $this->assertSame(1, AchievementBadge::query()
            ->where('user_id', $kid->id)
            ->where('badge_type', AchievementBadge::TYPE_UNSTOPPABLE)
            ->count());
        $this->assertSame(1, AchievementBadge::query()
            ->where('user_id', $kid->id)
            ->where('badge_type', AchievementBadge::TYPE_WEEKLY_STREAK)
            ->count());

        $this->actingAs($kid)
            ->getJson('/badges/all-web')
            ->assertOk()
            ->assertJsonPath('progress.unstoppable.completed', true)
            ->assertJsonPath('progress.unstoppable.current', 3);
    }

    public function test_reopened_goal_does_not_count_twice_toward_daily_momentum(): void
    {
        [$parent, $kid] = $this->familyUsers(pushEnabled: false);
        $goals = $this->activeGoals($parent, $kid, 2);

        $this->actingAs($kid)
            ->postJson("/goals/{$goals[0]->id}/complete-web")
            ->assertOk();
        $this->actingAs($parent)
            ->postJson("/goals/{$goals[0]->id}/reopen-web")
            ->assertOk();
        $this->actingAs($kid)
            ->postJson("/goals/{$goals[0]->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('daily_momentum', null);
        $this->actingAs($kid)
            ->postJson("/goals/{$goals[1]->id}/complete-web")
            ->assertOk()
            ->assertJsonPath('daily_momentum', null);

        $this->assertSame(2, (int) DailyCompletion::query()
            ->where('user_id', $kid->id)
            ->value('goals_completed'));
        $this->assertDatabaseMissing('achievement_badges', [
            'user_id' => $kid->id,
            'badge_type' => AchievementBadge::TYPE_UNSTOPPABLE,
        ]);
    }

    public function test_parent_momentum_push_replaces_third_goal_push_and_has_seven_day_cooldown(): void
    {
        $fakePush = new class extends FirebasePushService
        {
            public int $goalCompleted = 0;

            public int $parentMomentum = 0;

            public function sendGoalCompleted(User $parent, Goal $goal, User $child): void
            {
                $this->goalCompleted++;
            }

            public function sendDailyGoalMomentumToParent(User $parent, User $child, Goal $goal, bool $badgeEarned): void
            {
                $this->parentMomentum++;
            }

            public function sendAchievementBadgeToKid(User $kid, string $badgeType, int $threshold): void {}

            public function sendAchievementBadgeToParent(User $parent, User $child, string $badgeType, int $threshold): void {}
        };
        $this->app->instance(FirebasePushService::class, $fakePush);

        [$parent, $kid] = $this->familyUsers();
        foreach ($this->activeGoals($parent, $kid, 3) as $goal) {
            $this->actingAs($kid)->postJson("/goals/{$goal->id}/complete-web")->assertOk();
        }

        $this->assertSame(2, $fakePush->goalCompleted);
        $this->assertSame(1, $fakePush->parentMomentum);
        $this->assertNotNull(DailyCompletion::query()
            ->where('user_id', $kid->id)
            ->value('parent_notified_at'));

        $this->travel(1)->days();
        foreach ($this->activeGoals($parent, $kid, 3) as $goal) {
            $this->actingAs($kid)->postJson("/goals/{$goal->id}/complete-web")->assertOk();
        }

        $this->assertSame(5, $fakePush->goalCompleted);
        $this->assertSame(1, $fakePush->parentMomentum);
    }

    private function familyUsers(bool $pushEnabled = true): array
    {
        $family = Family::query()->create(['name' => 'Momentum Family']);
        $prefs = [
            'push_enabled' => $pushEnabled,
            'push_goal_completed' => $pushEnabled,
            'goal_completed' => false,
        ];
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
            'notification_prefs' => $prefs,
            'onboarding_completed_at' => now(),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
            'notification_prefs' => $prefs,
            'name' => 'Mila',
        ]);

        return [$parent, $kid];
    }

    private function activeGoals(User $parent, User $kid, int $count): array
    {
        return collect(range(1, $count))->map(fn (int $number) => Goal::query()->create([
            'family_id' => $kid->family_id,
            'child_id' => $kid->id,
            'title' => "Goal {$number} ".str()->random(6),
            'target_lemo' => 1,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
            'approved_by' => $parent->id,
            'approved_at' => now(),
        ]))->all();
    }
}
