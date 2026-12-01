<?php

namespace Tests\Feature;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Streak;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_kid_demo_start_is_idempotent_when_today_completion_exists(): void
    {
        $family = Family::query()->create(['name' => 'Demo Family']);
        $kid = User::factory()->create([
            'email' => 'demo@holdmylemonade.com',
            'name' => 'Mike',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        DailyCompletion::query()->create([
            'user_id' => $kid->id,
            'completion_date' => now()->toDateString(),
            'goals_completed' => 1,
        ]);

        Streak::query()->create([
            'user_id' => $kid->id,
            'current_streak' => 8,
            'longest_streak' => 8,
            'last_completion_date' => now()->toDateString(),
        ]);

        $this->get('/demo/start/kid')
            ->assertRedirect('/app');

        $this->assertAuthenticatedAs($kid);

        $this->get('/demo/start/kid')
            ->assertRedirect('/app');

        $this->assertDatabaseCount('daily_completions', 1);
    }
}
