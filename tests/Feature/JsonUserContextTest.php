<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JsonUserContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_requests_keep_timezone_and_country_inference_without_rewriting_the_family(): void
    {
        $family = Family::create(['name' => 'Context family']);
        $user = User::factory()->create([
            'family_id' => $family->id, 'role' => 'parent', 'onboarding_completed_at' => now(),
            'timezone' => null, 'last_locale' => 'en',
        ]);
        $this->actingAs($user)->withSession(['locale' => 'lt'])->withHeader('X-User-Timezone', 'Europe/Vilnius')
            ->getJson('/family/summary')->assertOk();
        $this->assertSame('Europe/Vilnius', $user->fresh()->timezone);
        $this->assertSame('lt', $user->fresh()->last_locale);
        $this->assertSame('LT', $family->refresh()->country_code);
        $this->assertSame('timezone', $family->country_source);
        $before = $family->getAttributes();
        $this->travel(1)->minutes();
        $this->getJson('/family/summary')->assertOk();
        $this->assertSame($before, $family->fresh()->getAttributes());
    }

    public function test_json_requests_do_not_save_invalid_timezones(): void
    {
        $family = Family::create(['name' => 'Context family']);
        $user = User::factory()->create([
            'family_id' => $family->id, 'role' => 'parent', 'onboarding_completed_at' => now(),
            'timezone' => 'Europe/Vilnius',
        ]);
        $this->actingAs($user)->withHeader('X-User-Timezone', 'Invalid/Timezone')
            ->getJson('/family/summary')->assertOk();
        $this->assertSame('Europe/Vilnius', $user->fresh()->timezone);
    }
}
