<?php

namespace Tests\Feature\Api;

use App\Models\DailyCompletion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StreakEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_kid_receives_empty_streak_payload(): void
    {
        $parent = User::factory()->create([
            'role' => 'parent',
        ]);

        Sanctum::actingAs($parent);

        $this->getJson('/api/v1/streaks')
            ->assertOk()
            ->assertJsonPath('current_streak', 0)
            ->assertJsonPath('longest_streak', 0)
            ->assertJsonMissingPath('completed_today')
            ->assertJsonPath('weekly_streak', [])
            ->assertJsonPath('badges', []);
    }

    public function test_kid_streak_payload_marks_completed_today_when_completion_exists(): void
    {
        $kid = User::factory()->create([
            'role' => 'kid',
            'timezone' => 'UTC',
        ]);

        DailyCompletion::query()->create([
            'user_id' => $kid->id,
            'completion_date' => now('UTC')->toDateString(),
            'goals_completed' => 1,
        ]);

        Sanctum::actingAs($kid);

        $this->getJson('/api/v1/streaks')
            ->assertOk()
            ->assertJsonPath('current_streak', 1)
            ->assertJsonPath('weekly_streak.completed_days', 1)
            ->assertJsonPath('weekly_streak.total_days', 7)
            ->assertJsonStructure([
                'completed_today',
                'freeze_min_streak',
                'freeze_limit',
                'freeze_used_this_week',
                'freeze_remaining_this_week',
                'freeze_week_starts_on',
                'freeze_resets_at',
                // Backwards compatibility for already released app versions.
                'freeze_used_this_month',
                'freeze_remaining_this_month',
                'freeze_unlocked',
                'weekly_streak' => [
                    'current_streak',
                    'longest_streak',
                    'start_date',
                    'end_date',
                    'completed_days',
                    'total_days',
                    'is_complete',
                    'days',
                ],
            ]);
    }
}
