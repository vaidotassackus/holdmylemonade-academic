<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\GoalTemplate;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FamilyResourcesAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_global_goal_templates_cannot_be_deleted_by_family_users(): void
    {
        [$family, $parent, $kid] = $this->familyUsers('Templates Family');
        $global = GoalTemplate::query()->create([
            'family_id' => null,
            'created_by' => $parent->id,
            'title' => 'Global template',
            'target_lemo' => 10,
            'is_shared' => true,
        ]);

        $this->actingAs($parent)
            ->deleteJson("/goal-templates/{$global->id}/delete-web")
            ->assertForbidden();

        $familyTemplate = GoalTemplate::query()->create([
            'family_id' => $family->id,
            'created_by' => $parent->id,
            'title' => 'Family template',
            'target_lemo' => 10,
            'is_shared' => true,
        ]);

        $this->actingAs($kid)
            ->deleteJson("/goal-templates/{$familyTemplate->id}/delete-web")
            ->assertForbidden();

        $this->actingAs($parent)
            ->deleteJson("/goal-templates/{$familyTemplate->id}/delete-web")
            ->assertOk();

        $this->assertDatabaseHas('goal_templates', ['id' => $global->id]);
        $this->assertDatabaseMissing('goal_templates', ['id' => $familyTemplate->id]);
    }

    public function test_family_leaderboard_ignores_requested_family_id(): void
    {
        [$familyA, $parentA, $kidA] = $this->familyUsers('Leaderboard A');
        [$familyB, , $kidB] = $this->familyUsers('Leaderboard B');

        app(WalletService::class)->credit($kidA->id, 12, 'test');
        app(WalletService::class)->credit($kidB->id, 99, 'test');

        Sanctum::actingAs($parentA);

        $this->getJson("/api/v1/leaderboard/family?family_id={$familyB->id}")
            ->assertOk()
            ->assertExactJson([
                [
                    'id' => $kidA->id,
                    'name' => $kidA->name,
                    'balance' => 12,
                ],
            ]);

        $this->assertNotSame($familyA->id, $familyB->id);
    }

    private function familyUsers(string $name): array
    {
        $family = Family::query()->create(['name' => $name]);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        return [$family, $parent, $kid];
    }
}
