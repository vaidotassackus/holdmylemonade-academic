<?php

namespace Tests\Unit;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\StreakFreeze;
use App\Models\User;
use App\Services\StreakService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StreakFreezeTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_premium_kid_can_use_one_freeze_per_week_after_five_day_streak(): void
    {
        Carbon::setTestNow('2026-03-03 12:00:00');

        [, $kid] = $this->createKid(isPremium: false);
        $this->addCompletions($kid, [
            '2026-02-25',
            '2026-02-26',
            '2026-02-27',
            '2026-02-28',
            '2026-03-01',
        ]);

        /** @var StreakService $service */
        $service = app(StreakService::class);
        $data = $service->getStreakData($kid);

        $this->assertSame(5, $data['current_streak']);
        $this->assertSame(1, $data['freeze_limit']);
        $this->assertSame(1, $data['freeze_used_this_week']);
        $this->assertSame(0, $data['freeze_remaining_this_week']);
        $this->assertTrue($data['freeze_unlocked']);

        $this->assertTrue(
            StreakFreeze::query()
                ->where('user_id', $kid->id)
                ->whereDate('freeze_date', '2026-03-02')
                ->exists()
        );
    }

    public function test_non_premium_streak_breaks_when_two_freeze_days_are_needed_in_same_week(): void
    {
        Carbon::setTestNow('2026-03-04 12:00:00');

        [, $kid] = $this->createKid(isPremium: false);
        $this->addCompletions($kid, [
            '2026-02-25',
            '2026-02-26',
            '2026-02-27',
            '2026-02-28',
            '2026-03-01',
        ]);

        /** @var StreakService $service */
        $service = app(StreakService::class);
        $data = $service->getStreakData($kid);

        $this->assertSame(0, $data['current_streak']);
        $this->assertSame(1, $data['freeze_limit']);
        $this->assertSame(1, $data['freeze_used_this_week']);
        $this->assertSame(0, $data['freeze_remaining_this_week']);
    }

    public function test_premium_kid_can_use_two_freezes_per_week(): void
    {
        Carbon::setTestNow('2026-03-04 12:00:00');

        [, $kid] = $this->createKid(isPremium: true);
        $this->addCompletions($kid, [
            '2026-02-25',
            '2026-02-26',
            '2026-02-27',
            '2026-02-28',
            '2026-03-01',
        ]);

        /** @var StreakService $service */
        $service = app(StreakService::class);
        $data = $service->getStreakData($kid);

        $this->assertSame(5, $data['current_streak']);
        $this->assertSame(2, $data['freeze_limit']);
        $this->assertSame(2, $data['freeze_used_this_week']);
        $this->assertSame(0, $data['freeze_remaining_this_week']);
        $this->assertDatabaseCount('streak_freezes', 2);
    }

    public function test_freeze_is_not_used_when_streak_is_below_five_days(): void
    {
        Carbon::setTestNow('2026-03-03 12:00:00');

        [, $kid] = $this->createKid(isPremium: false);
        $this->addCompletions($kid, [
            '2026-02-26',
            '2026-02-27',
            '2026-02-28',
            '2026-03-01',
        ]);

        /** @var StreakService $service */
        $service = app(StreakService::class);
        $data = $service->getStreakData($kid);

        $this->assertSame(0, $data['current_streak']);
        $this->assertSame(0, $data['freeze_used_this_week']);
        $this->assertSame(1, $data['freeze_remaining_this_week']);
        $this->assertFalse($data['freeze_unlocked']);
        $this->assertDatabaseCount('streak_freezes', 0);
    }

    public function test_freeze_balance_resets_at_monday_midnight(): void
    {
        Carbon::setTestNow('2026-03-08 23:59:00');

        [, $kid] = $this->createKid(isPremium: false);
        StreakFreeze::query()->create([
            'user_id' => $kid->id,
            'freeze_date' => '2026-03-02 00:00:00',
        ]);
        $this->addCompletions($kid, [
            '2026-03-08',
        ]);

        /** @var StreakService $service */
        $service = app(StreakService::class);
        $beforeReset = $service->getStreakData($kid);

        $this->assertSame(1, $beforeReset['freeze_used_this_week']);
        $this->assertSame(0, $beforeReset['freeze_remaining_this_week']);
        $this->assertSame('2026-03-09T00:00:00+00:00', $beforeReset['freeze_resets_at']);

        Carbon::setTestNow('2026-03-09 00:00:00');
        $afterReset = $service->getStreakData($kid);

        $this->assertSame(0, $afterReset['freeze_used_this_week']);
        $this->assertSame(1, $afterReset['freeze_remaining_this_week']);
        $this->assertSame('2026-03-09', $afterReset['freeze_week_starts_on']);
    }

    public function test_non_premium_kid_can_use_freezes_in_consecutive_weeks(): void
    {
        Carbon::setTestNow('2026-03-10 12:00:00');

        [, $kid] = $this->createKid(isPremium: false);
        $this->addCompletions($kid, [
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
        ]);

        /** @var StreakService $service */
        $service = app(StreakService::class);
        $data = $service->getStreakData($kid);

        $this->assertSame(11, $data['current_streak']);
        $this->assertSame(11, $data['longest_streak']);
        $this->assertSame(1, $data['freeze_limit']);
        $this->assertSame(1, $data['freeze_used_this_week']);
        $this->assertSame(0, $data['freeze_remaining_this_week']);
        $this->assertDatabaseHas('streak_freezes', [
            'user_id' => $kid->id,
            'freeze_date' => '2026-03-02 00:00:00',
        ]);
        $this->assertDatabaseHas('streak_freezes', [
            'user_id' => $kid->id,
            'freeze_date' => '2026-03-09 00:00:00',
        ]);
        $this->assertDatabaseCount('streak_freezes', 2);
    }

    public function test_legacy_month_fields_report_the_weekly_balance(): void
    {
        Carbon::setTestNow('2026-03-03 12:00:00');

        [, $kid] = $this->createKid(isPremium: false);
        StreakFreeze::query()->create([
            'user_id' => $kid->id,
            'freeze_date' => '2026-03-02',
        ]);

        $data = app(StreakService::class)->getStreakData($kid);

        $this->assertSame($data['freeze_used_this_week'], $data['freeze_used_this_month']);
        $this->assertSame($data['freeze_remaining_this_week'], $data['freeze_remaining_this_month']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createKid(bool $isPremium): array
    {
        $family = Family::query()->create([
            'name' => 'Freeze Family',
            'is_premium' => $isPremium,
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'is_premium' => $isPremium,
            'timezone' => 'UTC',
        ]);

        return [$family, $kid];
    }

    private function addCompletions(User $kid, array $dates): void
    {
        foreach ($dates as $date) {
            DailyCompletion::query()->create([
                'user_id' => $kid->id,
                'completion_date' => $date,
                'goals_completed' => 1,
            ]);
        }
    }
}
