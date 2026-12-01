<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\FirebasePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The pushes a parent can answer from the notification itself carry an
 * APNs category, so the native iOS app shows its buttons on them.
 */
class NativePushActionCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_proposed_goal_is_sent_with_its_category_and_other_pushes_without(): void
    {
        Cache::put('firebase_access_token', 'test-access-token', 60);
        config(['services.firebase.project_id' => 'test-project']);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/test-project/messages/1'])]);

        $family = Family::query()->create(['name' => 'Push Family']);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id]);
        $kid = User::factory()->create(['role' => 'kid', 'family_id' => $family->id, 'username' => 'push-kid']);
        UserDeviceToken::query()->create(['user_id' => $parent->id, 'token' => 'device-token-1', 'platform' => 'ios']);
        UserDeviceToken::query()->create(['user_id' => $kid->id, 'token' => 'device-token-2', 'platform' => 'ios']);
        $goal = Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'created_by' => $kid->id,
            'title' => 'Learn a song',
            'target_lemo' => 5,
            'status' => Goal::STATUS_PENDING,
        ]);

        $push = app(FirebasePushService::class);
        $push->sendGoalProposed($parent, $goal, $kid);
        $push->sendGoalApproved($kid, $goal, $parent);

        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0]->data()['message']);
        $this->assertCount(2, $sent);

        $proposed = $sent->firstWhere('data.type', 'goal_proposed');
        $this->assertSame('GOAL_PROPOSED', $proposed['apns']['payload']['aps']['category']);
        $this->assertSame((string) $goal->id, $proposed['data']['goal_id']);

        $approved = $sent->firstWhere('data.type', 'goal_approved');
        $this->assertArrayNotHasKey('category', $approved['apns']['payload']['aps']);
    }
}
