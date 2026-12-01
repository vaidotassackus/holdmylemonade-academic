<?php

namespace Tests\Feature\Access;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouteAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_for_protected_route(): void
    {
        $this->get('/family-goals')
            ->assertRedirect(route('login'));
    }

    public function test_parent_without_onboarding_can_only_open_dashboard_continuation(): void
    {
        $family = Family::query()->create(['name' => 'Access Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => null,
        ]);

        $this->actingAs($parent)
            ->get('/app')
            ->assertOk();

        $this->actingAs($parent)
            ->get('/family-goals')
            ->assertRedirect('/onboarding');
    }

    public function test_parent_can_access_family_goals_and_is_redirected_from_kid_goals_route(): void
    {
        $family = Family::query()->create(['name' => 'Parent Access Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $this->actingAs($parent)
            ->get('/family-goals')
            ->assertOk();

        $this->actingAs($parent)
            ->get('/goals')
            ->assertRedirect('/family-goals');
    }

    public function test_kid_can_access_goals_and_is_redirected_from_parent_only_route(): void
    {
        $family = Family::query()->create(['name' => 'Kid Access Family']);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $this->actingAs($kid)
            ->get('/goals')
            ->assertOk();

        $this->actingAs($kid)
            ->get('/family-goals')
            ->assertRedirect('/goals');
    }
}
