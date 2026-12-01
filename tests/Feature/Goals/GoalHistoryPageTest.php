<?php

namespace Tests\Feature\Goals;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GoalHistoryPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_kid_history_page_returns_paginated_month_groups_and_calendar_counts(): void
    {
        $family = Family::query()->create(['name' => 'History Family']);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        for ($i = 1; $i <= 25; $i++) {
            Goal::query()->create([
                'family_id' => $family->id,
                'child_id' => $kid->id,
                'created_by' => $kid->id,
                'completed_at' => now()->subDays($i - 1),
                'title' => sprintf('Goal %02d', $i),
                'description' => 'Completed goal for history pagination',
                'target_lemo' => $i,
                'progress_lemo' => $i,
                'status' => Goal::STATUS_COMPLETED,
            ]);
        }

        $this->actingAs($kid)
            ->get('/goals/history?page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Goals/History')
                ->where('pagination.current_page', 2)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 25)
                ->where('pagination.from', 21)
                ->where('pagination.to', 25)
                ->where('goalsByMonth.0.goals.0.title', 'Goal 21')
                ->missing('goalsByMonth.0.goals.0.reflection')
                ->has('calendarCompletions', 25)
            );
    }

    public function test_history_uses_kid_timezone_for_calendar_days_and_date_filters(): void
    {
        $family = Family::query()->create(['name' => 'Vilnius History Family']);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'created_by' => $kid->id,
            'completed_at' => Carbon::parse('2026-08-15 21:00:56', 'UTC'),
            'title' => 'Midnight goal',
            'description' => 'Completed just after midnight in Vilnius',
            'target_lemo' => 1,
            'progress_lemo' => 1,
            'status' => Goal::STATUS_COMPLETED,
        ]);

        $this->actingAs($kid)
            ->get('/goals/history?from=2026-08-16&to=2026-08-16')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Goals/History')
                ->where('pagination.total', 1)
                ->where('goalsByMonth.0.month', '2026-08')
                ->where('goalsByMonth.0.goals.0.title', 'Midnight goal')
                ->where('calendarCompletions.0.date', '2026-08-16')
                ->where('calendarCompletions.0.count', 1)
            );
    }
}
