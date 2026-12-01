<?php

namespace Tests\Feature\Streak;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Streak;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RecalculateStreaksCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_repairs_streaks_broken_by_the_old_rolling_window(): void
    {
        Carbon::setTestNow('2026-03-10 12:00:00');

        $kid = $this->createKidWithConsecutiveWeeklyFreezes();
        Streak::query()->create([
            'user_id' => $kid->id,
            'current_streak' => 0,
            'longest_streak' => 5,
            'last_completion_date' => '2026-03-08',
        ]);

        $this->artisan('streaks:recalculate')->assertSuccessful();

        $streak = $kid->streak()->firstOrFail();
        $this->assertSame(11, $streak->current_streak);
        $this->assertSame(11, $streak->longest_streak);
        $this->assertDatabaseHas('streak_freezes', [
            'user_id' => $kid->id,
            'freeze_date' => '2026-03-02 00:00:00',
        ]);
        $this->assertDatabaseHas('streak_freezes', [
            'user_id' => $kid->id,
            'freeze_date' => '2026-03-09 00:00:00',
        ]);

        $this->artisan('streaks:recalculate')->assertSuccessful();
        $this->assertDatabaseCount('streak_freezes', 2);
    }

    public function test_dry_run_does_not_change_streaks_or_create_freezes(): void
    {
        Carbon::setTestNow('2026-03-10 12:00:00');

        $kid = $this->createKidWithConsecutiveWeeklyFreezes();
        Streak::query()->create([
            'user_id' => $kid->id,
            'current_streak' => 0,
            'longest_streak' => 5,
            'last_completion_date' => '2026-03-08',
        ]);

        $this->artisan('streaks:recalculate --dry-run')->assertSuccessful();

        $streak = $kid->streak()->firstOrFail();
        $this->assertSame(0, $streak->current_streak);
        $this->assertSame(5, $streak->longest_streak);
        $this->assertDatabaseCount('streak_freezes', 0);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createKidWithConsecutiveWeeklyFreezes(): User
    {
        $family = Family::query()->create([
            'name' => 'Recalculation Family',
            'is_premium' => false,
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'timezone' => 'UTC',
        ]);

        foreach ([
            '2026-02-25',
            '2026-02-26',
            '2026-02-27',
            '2026-02-28',
            '2026-03-01',
            '2026-03-03',
            '2026-03-04',
            '2026-03-05',
            '2026-03-06',
            '2026-03-07',
            '2026-03-08',
        ] as $date) {
            DailyCompletion::query()->create([
                'user_id' => $kid->id,
                'completion_date' => $date,
                'goals_completed' => 1,
            ]);
        }

        return $kid;
    }
}
