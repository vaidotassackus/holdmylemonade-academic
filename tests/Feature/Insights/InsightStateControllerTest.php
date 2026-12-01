<?php

namespace Tests\Feature\Insights;

use App\Models\Family;
use App\Models\User;
use App\Models\UserInsightState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsightStateControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_persist_dismissed_and_acted_on_insight_states(): void
    {
        $family = Family::query()->create(['name' => 'Insight State Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $dismissResponse = $this->actingAs($parent)->postJson('/insights/state', [
            'insight_id' => 'low_completion',
            'status' => 'dismissed',
        ]);

        $dismissResponse->assertOk()
            ->assertJsonPath('state.insight_id', 'low_completion')
            ->assertJsonPath('state.status', 'dismissed');

        $this->assertDatabaseHas('user_insight_states', [
            'user_id' => $parent->id,
            'insight_id' => 'low_completion',
            'status' => 'dismissed',
        ]);

        $actedOnResponse = $this->actingAs($parent)->postJson('/insights/state', [
            'insight_id' => 'low_redemption',
            'status' => 'acted_on',
        ]);

        $actedOnResponse->assertOk()
            ->assertJsonPath('state.insight_id', 'low_redemption')
            ->assertJsonPath('state.status', 'acted_on');

        $this->assertDatabaseHas('user_insight_states', [
            'user_id' => $parent->id,
            'insight_id' => 'low_redemption',
            'status' => 'acted_on',
        ]);

        $state = UserInsightState::query()
            ->where('user_id', $parent->id)
            ->where('insight_id', 'low_redemption')
            ->first();

        $this->assertNotNull($state?->acted_at);
        $this->assertNotNull($state?->hidden_until);
    }

    public function test_kid_cannot_persist_insight_state(): void
    {
        $family = Family::query()->create(['name' => 'Kid Insight State Family']);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $this->actingAs($kid)
            ->postJson('/insights/state', [
                'insight_id' => 'low_completion',
                'status' => 'dismissed',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('user_insight_states', 0);
    }
}
