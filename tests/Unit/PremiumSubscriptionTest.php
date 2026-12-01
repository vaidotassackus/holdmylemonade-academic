<?php

namespace Tests\Unit;

use App\Models\Family;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PremiumSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_family_has_active_premium_subscription(): void
    {
        $family = Family::create([
            'name' => 'Test Family',
        ]);

        $family->premiumSubscriptions()->create([
            'status' => 'active',
            'started_at' => now(),
        ]);

        $this->assertTrue($family->hasActivePremium());
    }

    public function test_family_is_not_premium_when_subscription_ended(): void
    {
        $family = Family::create([
            'name' => 'Test Family',
        ]);

        $family->premiumSubscriptions()->create([
            'status' => 'active',
            'started_at' => now()->subDays(5),
            'ends_at' => now()->subDay(),
        ]);

        $this->assertFalse($family->hasActivePremium());
    }
}
