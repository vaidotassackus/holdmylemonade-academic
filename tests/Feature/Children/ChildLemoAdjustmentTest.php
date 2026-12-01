<?php

namespace Tests\Feature\Children;

use App\Models\Family;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChildLemoAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_can_take_lemo_from_child_in_same_family(): void
    {
        $family = Family::query()->create(['name' => 'Lemo Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'name' => 'Mila',
        ]);

        $wallet = app(WalletService::class);
        $wallet->credit($kid->id, 15, 'seed_balance', $parent->id);

        $this->actingAs($parent)
            ->postJson("/children/{$kid->id}/take-lemo", [
                'amount' => 6,
                'reason' => 'Manual correction',
            ])
            ->assertOk()
            ->assertJsonPath('message', __('family.flash.lemo_taken', ['amount' => 6, 'name' => 'Mila']))
            ->assertJsonPath('kids.0.balance', 9);

        $this->assertSame(9, $wallet->getBalance($kid->id));
    }

    public function test_parent_cannot_take_more_lemo_than_child_has(): void
    {
        $family = Family::query()->create(['name' => 'Lemo Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        app(WalletService::class)->credit($kid->id, 3, 'seed_balance', $parent->id);

        $this->actingAs($parent)
            ->postJson("/children/{$kid->id}/take-lemo", [
                'amount' => 5,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', __('family.error.not_enough_lemo'));
    }
}
