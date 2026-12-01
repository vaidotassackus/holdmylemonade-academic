<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WeeklyGoalRankingsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_refresh_weekly_goal_rankings_ranks_kids_by_completed_goals(): void
    {
        config(['services.weekly_goal_rankings.timezone' => 'Europe/Vilnius']);
        Carbon::setTestNow(Carbon::parse('2026-06-10 12:00:00', 'Europe/Vilnius'));

        $family = Family::query()->create(['name' => 'Ranking Family']);
        $demoFamily = Family::forceCreate(['name' => 'Demo Ranking Family', 'is_demo' => true]);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $firstKid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $secondKid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $thirdKid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $demoKid = User::factory()->create([
            'email' => 'demo@holdmylemonade.com',
            'role' => 'kid',
            'family_id' => $demoFamily->id,
        ]);

        $this->createCompletedGoals($firstKid, $parent, 3, '2026-06-10 09:00:00');
        $this->createCompletedGoals($secondKid, $parent, 1, '2026-06-10 10:00:00');
        $this->createCompletedGoals($thirdKid, $parent, 3, '2026-06-10 11:00:00');
        // A demo sibling without the demo address is still a demo kid.
        $demoSibling = User::factory()->create([
            'role' => 'kid',
            'family_id' => $demoFamily->id,
        ]);

        $this->createCompletedGoals($demoKid, $parent, 10, '2026-06-10 12:00:00');
        $this->createCompletedGoals($demoSibling, $parent, 8, '2026-06-10 12:30:00');
        $this->createCompletedGoals($firstKid, $parent, 2, '2026-06-01 12:00:00');

        $this->artisan('weekly-goal-rankings:refresh', ['--date' => '2026-06-10'])
            ->assertSuccessful();

        $this->assertDatabaseHas('weekly_goal_rankings', [
            'week_start_date' => '2026-06-04',
            'week_end_date' => '2026-06-10',
            'user_id' => $firstKid->id,
            'completed_goals_count' => 3,
            'rank' => 1,
            'participants_count' => 3,
        ]);

        $this->assertDatabaseHas('weekly_goal_rankings', [
            'week_start_date' => '2026-06-04',
            'user_id' => $thirdKid->id,
            'completed_goals_count' => 3,
            'rank' => 1,
            'participants_count' => 3,
        ]);

        $this->assertDatabaseHas('weekly_goal_rankings', [
            'week_start_date' => '2026-06-04',
            'user_id' => $secondKid->id,
            'completed_goals_count' => 1,
            'rank' => 3,
            'participants_count' => 3,
        ]);

        $this->assertDatabaseMissing('weekly_goal_rankings', [
            'user_id' => $demoKid->id,
        ]);

        $this->assertDatabaseMissing('weekly_goal_rankings', [
            'family_id' => $demoFamily->id,
        ]);
    }

    private function createCompletedGoals(User $kid, User $creator, int $count, string $completedAt): void
    {
        $completedAtUtc = Carbon::parse($completedAt, 'Europe/Vilnius')->utc();

        for ($i = 1; $i <= $count; $i++) {
            Goal::query()->create([
                'family_id' => $kid->family_id,
                'child_id' => $kid->id,
                'title' => "Completed goal {$kid->id}-{$i}-{$completedAt}",
                'target_lemo' => 1,
                'progress_lemo' => 1,
                'status' => Goal::STATUS_COMPLETED,
                'created_by' => $creator->id,
                'approved_by' => $creator->id,
                'approved_at' => $completedAtUtc->copy()->subHour(),
                'completed_at' => $completedAtUtc,
            ]);
        }
    }
}
