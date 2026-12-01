<?php

namespace Tests\Feature\Api;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\Streak;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\FirebasePushService;
use App\Services\StreakService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The native Android app (2.0 and later) draws its own notifications: it
 * gets data alone, so it can add the buttons, and data messages that put
 * the streak countdown up and take it down. The old Android app (a WebView)
 * and iPhones keep the notification payload.
 */
class NativeAndroidPushTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Cache::put('firebase_access_token', 'test-access-token', now()->addYear());
        config(['services.firebase.project_id' => 'test-project']);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/test-project/messages/1'])]);

        $family = Family::query()->create(['name' => 'Android Family']);
        $this->parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id]);
        $this->kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'username' => 'android-kid',
            'timezone' => 'Europe/Vilnius',
            'last_locale' => 'en',
        ]);
    }

    private function phone(User $user, string $token, string $platform, ?string $version): UserDeviceToken
    {
        return UserDeviceToken::query()->create([
            'user_id' => $user->id,
            'token' => $token,
            'platform' => $platform,
            'app_version' => $version,
        ]);
    }

    /** @return \Illuminate\Support\Collection<string, array<string, mixed>> */
    private function messagesByToken()
    {
        return collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->data()['message'])
            ->keyBy('token');
    }

    private function pendingGoal(): Goal
    {
        return Goal::query()->create([
            'family_id' => $this->kid->family_id,
            'child_id' => $this->kid->id,
            'created_by' => $this->kid->id,
            'title' => 'Learn a song',
            'target_lemo' => 5,
            'status' => Goal::STATUS_PENDING,
        ]);
    }

    public function test_the_native_android_app_gets_data_alone_and_everyone_else_a_notification(): void
    {
        $this->phone($this->parent, 'android-native', 'android', '2.0.0');
        $this->phone($this->parent, 'android-webview', 'android', '1.0.20');
        $this->phone($this->parent, 'android-unknown', 'android', null);
        $this->phone($this->parent, 'iphone', 'ios', '2.0.0');
        $goal = $this->pendingGoal();

        app(FirebasePushService::class)->sendGoalProposed($this->parent, $goal, $this->kid);

        $messages = $this->messagesByToken();
        $this->assertCount(4, $messages);

        $native = $messages['android-native'];
        $this->assertArrayNotHasKey('notification', $native);
        $this->assertArrayNotHasKey('apns', $native);
        $this->assertSame('high', $native['android']['priority']);
        $this->assertSame('goal_proposed', $native['data']['type']);
        $this->assertSame((string) $goal->id, $native['data']['goal_id']);
        $this->assertSame('/family-goals?tab=pending&goal='.$goal->id, $native['data']['url']);
        $this->assertStringContainsString('🍋', $native['data']['title']);
        $this->assertStringContainsString('Learn a song', $native['data']['body']);

        foreach (['android-webview', 'android-unknown', 'iphone'] as $token) {
            $this->assertSame($native['data']['title'], $messages[$token]['notification']['title']);
            $this->assertSame('hml_notifications', $messages[$token]['android']['notification']['channel_id']);
            $this->assertArrayNotHasKey('title', $messages[$token]['data']);
        }
    }

    private function giveKidAWaitingStreak(int $days = 5): void
    {
        Streak::query()->create([
            'user_id' => $this->kid->id,
            'current_streak' => $days,
            'longest_streak' => $days,
            'last_completion_date' => now('Europe/Vilnius')->subDay()->toDateString(),
        ]);
        for ($back = 1; $back <= $days; $back++) {
            DailyCompletion::query()->create([
                'user_id' => $this->kid->id,
                'completion_date' => now('Europe/Vilnius')->subDays($back)->toDateString(),
                'goals_completed' => 1,
            ]);
        }
        Goal::query()->create([
            'family_id' => $this->kid->family_id,
            'child_id' => $this->kid->id,
            'created_by' => $this->parent->id,
            'title' => 'Read 10 pages',
            'target_lemo' => 5,
            'status' => Goal::STATUS_ACTIVE,
        ]);
    }

    public function test_the_streak_countdown_starts_on_a_native_android_phone_and_ends_with_a_goal(): void
    {
        $this->travelTo(Carbon::create(2026, 11, 11, 20, 5, 0, 'Europe/Vilnius'));
        $this->giveKidAWaitingStreak(5);
        $this->phone($this->kid, 'kid-android', 'android', '2.0.0');
        $this->phone($this->kid, 'kid-old-android', 'android', '1.0.20');

        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        $started = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->data()['message'])
            ->filter(fn ($message) => ($message['data']['type'] ?? null) === 'streak_countdown');
        $this->assertCount(1, $started);
        $start = $started->first();
        $this->assertSame('kid-android', $start['token']);
        $this->assertArrayNotHasKey('notification', $start);
        $this->assertSame('start', $start['data']['event']);
        $this->assertSame('5', $start['data']['streak']);
        $this->assertSame(
            (string) Carbon::create(2026, 11, 12, 0, 0, 0, 'Europe/Vilnius')->timestamp,
            $start['data']['ends_at']
        );

        app(StreakService::class)->recordCompletion($this->kid);

        $ended = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->data()['message'])
            ->filter(fn ($message) => ($message['data']['event'] ?? null) === 'end');
        $this->assertCount(1, $ended);
        $this->assertSame('kid-android', $ended->first()['token']);
        $this->assertSame('6', $ended->first()['data']['streak']);
        $this->assertSame('1', $ended->first()['data']['saved']);
    }

    public function test_a_goal_finished_in_the_morning_sends_no_countdown_message(): void
    {
        $this->travelTo(Carbon::create(2026, 11, 11, 9, 0, 0, 'Europe/Vilnius'));
        $this->giveKidAWaitingStreak(5);
        $this->phone($this->kid, 'kid-android', 'android', '2.0.0');

        app(StreakService::class)->recordCompletion($this->kid);

        $this->assertCount(0, collect(Http::recorded())
            ->filter(fn ($pair) => ($pair[0]->data()['message']['data']['type'] ?? null) === 'streak_countdown'));
    }

    public function test_an_evening_goal_ends_a_countdown_the_app_may_have_started_itself(): void
    {
        $this->travelTo(Carbon::create(2026, 11, 11, 21, 30, 0, 'Europe/Vilnius'));
        $this->giveKidAWaitingStreak(5);
        $this->phone($this->kid, 'kid-android', 'android', '2.0.0');

        app(StreakService::class)->recordCompletion($this->kid);

        $ended = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->data()['message'])
            ->filter(fn ($message) => ($message['data']['event'] ?? null) === 'end');
        $this->assertCount(1, $ended);
    }

    public function test_a_parents_native_android_phone_counts_the_kids_streak_down(): void
    {
        $this->travelTo(Carbon::create(2026, 11, 11, 20, 5, 0, 'Europe/Vilnius'));
        $this->kid->forceFill(['name' => 'Mike Lemon'])->save();
        $this->giveKidAWaitingStreak(5);
        $this->phone($this->parent, 'parent-android', 'android', '2.0.0');

        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        // One data message, and no plain reminder next to it.
        $toParent = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->data()['message'])
            ->filter(fn ($message) => $message['token'] === 'parent-android');
        $this->assertCount(1, $toParent);
        $start = $toParent->first();
        $this->assertArrayNotHasKey('notification', $start);
        $this->assertSame('streak_countdown', $start['data']['type']);
        $this->assertSame('start', $start['data']['event']);
        $this->assertSame('5', $start['data']['streak']);
        $this->assertSame((string) $this->kid->id, $start['data']['kid_id']);
        $this->assertSame('Mike', $start['data']['kid_name']);
        $this->assertSame(
            (string) Carbon::create(2026, 11, 12, 0, 0, 0, 'Europe/Vilnius')->timestamp,
            $start['data']['ends_at']
        );

        app(StreakService::class)->recordCompletion($this->kid);

        $ended = collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->data()['message'])
            ->filter(fn ($message) => ($message['data']['event'] ?? null) === 'end');
        $this->assertCount(1, $ended);
        $this->assertSame('parent-android', $ended->first()['token']);
        $this->assertSame((string) $this->kid->id, $ended->first()['data']['kid_id']);
        $this->assertSame('6', $ended->first()['data']['streak']);
    }
}
