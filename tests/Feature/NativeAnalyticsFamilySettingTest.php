<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NativeAnalyticsFamilySettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_native_analytics_is_enabled_by_default_for_a_new_family(): void
    {
        $family = Family::query()->create(['name' => 'Analytics Family']);

        $this->assertTrue($family->native_analytics_enabled);
        $this->assertNull($family->native_analytics_preference_updated_at);
    }

    public function test_parent_can_disable_and_enable_family_native_analytics(): void
    {
        [$parent, $family] = $this->createFamily();

        $this->actingAs($parent)
            ->patchJson('/settings/native-analytics', ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('enabled', false);

        $family->refresh();
        $this->assertFalse($family->native_analytics_enabled);
        $this->assertNotNull($family->native_analytics_preference_updated_at);

        $this->actingAs($parent)
            ->patchJson('/settings/native-analytics', ['enabled' => true])
            ->assertOk()
            ->assertJsonPath('enabled', true);

        $this->assertTrue($family->fresh()->native_analytics_enabled);
    }

    public function test_kid_cannot_change_family_native_analytics_setting(): void
    {
        [, $family] = $this->createFamily();
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $this->actingAs($kid)
            ->patchJson('/settings/native-analytics', ['enabled' => false])
            ->assertForbidden();

        $this->assertTrue($family->fresh()->native_analytics_enabled);
    }

    public function test_kid_receives_family_native_analytics_setting_through_shared_props(): void
    {
        [, $family] = $this->createFamily();
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $this->actingAs($kid)
            ->get('/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Index')
                ->where('auth.family.native_analytics_enabled', true)
            );
    }

    private function createFamily(): array
    {
        $family = Family::query()->create(['name' => 'Analytics Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        return [$parent, $family];
    }
}
