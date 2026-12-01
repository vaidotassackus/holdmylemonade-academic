<?php

namespace Tests\Feature\Onboarding;

use App\Models\Award;
use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkippedOnboardingAwardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_skipping_onboarding_still_leaves_something_to_spend_lemo_on(): void
    {
        $parent = $this->parent();

        $this->actingAs($parent)->post('/onboarding/skip')->assertRedirect();

        $awards = Award::where('family_id', $parent->family_id)->get();
        $this->assertNotEmpty($awards, 'goals with no reward make the whole loop pointless');
        $this->assertTrue($awards->every(fn (Award $a) => $a->price_lemo > 0));
    }

    public function test_the_starter_rewards_are_cheap_enough_to_actually_reach(): void
    {
        $parent = $this->parent();

        $this->actingAs($parent)->post('/onboarding/skip');

        $this->assertLessThanOrEqual(
            15,
            (int) Award::where('family_id', $parent->family_id)->min('price_lemo'),
            'a first reward nobody can reach is no better than no reward'
        );
    }

    public function test_a_family_that_already_has_rewards_is_left_alone(): void
    {
        $parent = $this->parent();
        Award::create([
            'family_id' => $parent->family_id,
            'title' => 'Tėvų sugalvotas',
            'price_lemo' => 40,
            'created_by' => $parent->id,
        ]);

        $this->actingAs($parent)->post('/onboarding/skip');

        $awards = Award::where('family_id', $parent->family_id)->get();
        $this->assertCount(1, $awards, 'we should not bury the parent choice under defaults');
        $this->assertSame('Tėvų sugalvotas', $awards->first()->title);
    }

    public function test_rewards_are_created_in_the_family_language(): void
    {
        $parent = $this->parent('de');

        $this->actingAs($parent)->post('/onboarding/skip');

        $titles = Award::where('family_id', $parent->family_id)->pluck('title')->implode(' ');
        $this->assertStringContainsString('Bildschirmzeit', $titles);
    }

    private function parent(string $locale = 'lt'): User
    {
        $family = Family::create(['name' => 'Testų šeima', 'default_locale' => $locale]);

        return User::factory()->create([
            'family_id' => $family->id,
            'role' => 'parent',
            'last_locale' => $locale,
        ]);
    }
}
