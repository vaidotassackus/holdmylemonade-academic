<?php

namespace Tests\Unit;

use App\Models\DailyCompletion;
use App\Models\User;
use App\Services\WeeklyStreakService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WeeklyStreakServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_the_current_monday_to_sunday_progress(): void
    {
        $kid = User::factory()->create([
            'role' => 'kid',
            'timezone' => 'UTC',
        ]);

        foreach (['2026-08-24', '2026-08-26'] as $date) {
            DailyCompletion::query()->create([
                'user_id' => $kid->id,
                'completion_date' => $date,
                'goals_completed' => 1,
            ]);
        }

        $data = app(WeeklyStreakService::class)->getData(
            $kid,
            Carbon::parse('2026-08-26 12:00:00', 'UTC'),
        );

        $this->assertSame(1, $data['current_streak']);
        $this->assertSame(1, $data['longest_streak']);
        $this->assertSame('2026-08-24', $data['start_date']);
        $this->assertSame('2026-08-30', $data['end_date']);
        $this->assertSame(2, $data['completed_days']);
        $this->assertSame(7, $data['total_days']);
        $this->assertFalse($data['is_complete']);
        $this->assertCount(7, $data['days']);
        $this->assertTrue($data['days'][0]['completed']);
        $this->assertTrue($data['days'][2]['completed']);
        $this->assertTrue($data['days'][2]['is_today']);
        $this->assertTrue($data['days'][3]['is_future']);
    }

    public function test_it_counts_consecutive_active_calendar_weeks(): void
    {
        $kid = User::factory()->create([
            'role' => 'kid',
            'timezone' => 'UTC',
        ]);

        foreach (['2026-08-03', '2026-08-10', '2026-08-17', '2026-08-24'] as $date) {
            DailyCompletion::query()->create([
                'user_id' => $kid->id,
                'completion_date' => $date,
                'goals_completed' => 1,
            ]);
        }

        $data = app(WeeklyStreakService::class)->getData(
            $kid,
            Carbon::parse('2026-08-26 12:00:00', 'UTC'),
        );

        $this->assertSame(4, $data['current_streak']);
        $this->assertSame(4, $data['longest_streak']);
    }
}
