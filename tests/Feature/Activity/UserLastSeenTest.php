<?php

namespace Tests\Feature\Activity;

use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserLastSeenTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_web_heartbeat_updates_last_seen_after_the_touch_interval(): void
    {
        Carbon::setTestNow('2026-07-21 09:00:00');

        $user = User::factory()->create([
            'last_seen_at' => now()->subHour(),
        ]);

        $this->actingAs($user)
            ->post('/activity/heartbeat')
            ->assertNoContent();

        $this->assertTrue($user->refresh()->last_seen_at->equalTo(now()));
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $user->id,
            'family_id' => $user->family_id,
            'source' => 'web',
            'occurred_at' => now(),
        ]);

        Carbon::setTestNow(now()->addMinutes(6));

        $this->post('/activity/heartbeat')->assertNoContent();

        $this->assertTrue($user->refresh()->last_seen_at->equalTo(now()));
        $this->assertSame(2, UserActivityLog::where('user_id', $user->id)->count());
    }

    public function test_api_heartbeat_updates_last_seen_for_sanctum_user(): void
    {
        Carbon::setTestNow('2026-07-21 10:00:00');

        $user = User::factory()->create([
            'last_seen_at' => now()->subHour(),
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/activity/heartbeat', [], [
            'X-HML-Client' => 'app',
        ])
            ->assertNoContent();

        $this->assertTrue($user->refresh()->last_seen_at->equalTo(now()));
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $user->id,
            'source' => 'app',
            'occurred_at' => now(),
        ]);
    }

    public function test_heartbeat_requires_authentication(): void
    {
        $this->post('/activity/heartbeat')->assertRedirect('/login');
        $this->postJson('/api/v1/activity/heartbeat')->assertUnauthorized();
    }
}
