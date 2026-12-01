<?php

namespace Tests\Feature\Security;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OnboardingAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public static function mutations(): array
    {
        return array_map(fn ($path) => [$path], ['step', 'child', 'goal', 'award', 'complete', 'skip', 'role']);
    }

    #[DataProvider('mutations')]
    public function test_children_cannot_execute_parent_onboarding_actions(string $action): void
    {
        $family = Family::create(['name' => 'Protected family']);
        $child = User::factory()->create(['role' => 'kid', 'family_id' => $family->id]);

        $this->actingAs($child)->postJson('/onboarding/'.$action, [
            'step' => 1,
            'name' => 'Unauthorized sibling',
            'username' => 'unauthorized-sibling',
            'child_id' => $child->id,
            'title' => 'Unauthorized goal or award',
            'target_lemo' => 900000,
            'price_lemo' => 1,
            'role_in_family' => 'father',
        ])->assertForbidden();

        $this->assertDatabaseCount('goals', 0);
        $this->assertDatabaseCount('awards', 0);
        $this->assertDatabaseCount('users', 1);
        $this->assertNull($child->fresh()->onboarding_completed_at);
    }

    public function test_parent_can_create_a_goal_only_for_own_family(): void
    {
        $family = Family::create(['name' => 'Protected family']);
        $otherFamily = Family::create(['name' => 'Other family']);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id]);
        $child = User::factory()->create(['role' => 'kid', 'family_id' => $family->id]);
        $otherChild = User::factory()->create(['role' => 'kid', 'family_id' => $otherFamily->id]);

        $data = ['title' => 'First goal', 'target_lemo' => 10, 'child_id' => $otherChild->id];
        $this->actingAs($parent)->post('/onboarding/goal', $data)->assertSessionHasErrors('child_id');
        $this->assertDatabaseCount('goals', 0);
        $this->post('/onboarding/goal', [...$data, 'child_id' => $child->id])->assertSessionHasNoErrors();
        $goal = Goal::firstOrFail();
        $this->assertSame($parent->id, $goal->created_by);
        $this->assertSame('active', $goal->status);
    }
}
