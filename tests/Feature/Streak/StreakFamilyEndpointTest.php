<?php

namespace Tests\Feature\Streak;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StreakFamilyEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_family_streak_endpoint_returns_only_kids_from_same_family(): void
    {
        $familyA = Family::query()->create(['name' => 'Streak Family A']);
        $familyB = Family::query()->create(['name' => 'Streak Family B']);

        $parentA = User::factory()->create([
            'role' => 'parent',
            'family_id' => $familyA->id,
            'onboarding_completed_at' => now(),
        ]);

        $kidA1 = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyA->id,
        ]);

        $kidA2 = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyA->id,
        ]);

        $kidB = User::factory()->create([
            'role' => 'kid',
            'family_id' => $familyB->id,
        ]);

        DailyCompletion::query()->create([
            'user_id' => $kidA1->id,
            'completion_date' => now()->toDateString(),
            'goals_completed' => 1,
        ]);

        DailyCompletion::query()->create([
            'user_id' => $kidA2->id,
            'completion_date' => now()->toDateString(),
            'goals_completed' => 2,
        ]);

        DailyCompletion::query()->create([
            'user_id' => $kidB->id,
            'completion_date' => now()->toDateString(),
            'goals_completed' => 3,
        ]);

        $response = $this->actingAs($parentA)->getJson('/streaks/family-web');
        $response->assertOk();

        $streaks = $response->json('streaks');

        $this->assertIsArray($streaks);
        $this->assertCount(2, $streaks);
        $this->assertArrayHasKey((string) $kidA1->id, $streaks);
        $this->assertArrayHasKey((string) $kidA2->id, $streaks);
        $this->assertArrayNotHasKey((string) $kidB->id, $streaks);

        $kidA1Payload = $streaks[(string) $kidA1->id];
        $this->assertArrayHasKey('current_streak', $kidA1Payload);
        $this->assertArrayHasKey('longest_streak', $kidA1Payload);
        $this->assertArrayHasKey('completed_today', $kidA1Payload);
        $this->assertArrayHasKey('freeze_remaining_this_week', $kidA1Payload);
        $this->assertArrayHasKey('freeze_resets_at', $kidA1Payload);
        $this->assertArrayHasKey('weekly_streak', $kidA1Payload);
        $this->assertSame(1, $kidA1Payload['weekly_streak']['completed_days']);
        $this->assertCount(7, $kidA1Payload['weekly_streak']['days']);
    }
}
