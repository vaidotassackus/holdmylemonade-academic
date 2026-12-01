<?php

namespace Tests\Feature\Api;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\LiveActivityToken;
use App\Models\Streak;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\StreakService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The streak countdown on the lock screen (the native iOS app's Live
 * Activity): the server starts it four hours before midnight, ends it when
 * a goal is done, and takes it down after midnight.
 */
class NativeStreakLiveActivityTest extends TestCase
{
    use RefreshDatabase;

    private const START_TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';

    private const ACTIVITY_TOKEN = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        // Long enough to outlive the tests' travels through time.
        Cache::put('firebase_access_token', 'test-access-token', now()->addYear());
        config(['services.firebase.project_id' => 'test-project']);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/test-project/messages/1'])]);

        $family = Family::query()->create(['name' => 'Countdown Family']);
        $this->parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id]);
        $this->kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'username' => 'countdown-kid',
            'timezone' => 'Europe/Vilnius',
            'last_locale' => 'en',
        ]);
    }

    /** Wednesday evening in Vilnius, five minutes into the given hour. */
    private function travelToVilnius(int $hour, int $day = 11): void
    {
        $this->travelTo(Carbon::create(2026, 11, $day, $hour, 5, 0, 'Europe/Vilnius'));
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

    private function registerPhone(?string $startToken = self::START_TOKEN): UserDeviceToken
    {
        return UserDeviceToken::query()->create([
            'user_id' => $this->kid->id,
            'token' => 'fcm-kid-phone',
            'platform' => 'ios',
            'streak_activity_start_token' => $startToken,
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    private function liveActivityMessages()
    {
        return collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->data()['message'])
            ->filter(fn ($message) => isset($message['apns']['live_activity_token']))
            ->values();
    }

    public function test_the_app_registers_its_start_token_with_the_device_token(): void
    {
        Sanctum::actingAs($this->kid);

        $this->postJson('/api/v1/device-tokens', [
            'token' => 'fcm-kid-phone',
            'platform' => 'ios',
            'streak_activity_start_token' => self::START_TOKEN,
        ])->assertOk();

        $this->assertSame(self::START_TOKEN, UserDeviceToken::query()->sole()->streak_activity_start_token);

        // A registration without it (an older build, Android) keeps it.
        $this->postJson('/api/v1/device-tokens', ['token' => 'fcm-kid-phone', 'platform' => 'ios'])->assertOk();
        $this->assertSame(self::START_TOKEN, UserDeviceToken::query()->sole()->streak_activity_start_token);

        $this->postJson('/api/v1/device-tokens', [
            'token' => 'fcm-kid-phone',
            'platform' => 'ios',
            'streak_activity_start_token' => 'not hex!',
        ])->assertStatus(422);
    }

    public function test_the_app_reports_a_running_activity_only_for_its_own_phone(): void
    {
        $this->registerPhone();

        Sanctum::actingAs($this->kid);
        $this->postJson('/api/v1/device-tokens/live-activity', [
            'device_token' => 'fcm-kid-phone',
            'activity_token' => self::ACTIVITY_TOKEN,
        ])->assertOk();
        // The system hands the same token out again: still one row.
        $this->postJson('/api/v1/device-tokens/live-activity', [
            'device_token' => 'fcm-kid-phone',
            'activity_token' => self::ACTIVITY_TOKEN,
        ])->assertOk();
        $this->assertSame(1, LiveActivityToken::query()->count());

        $this->postJson('/api/v1/device-tokens/live-activity', [
            'device_token' => 'fcm-kid-phone',
            'activity_token' => 'zzzz',
        ])->assertStatus(422);

        Sanctum::actingAs($this->parent);
        $this->postJson('/api/v1/device-tokens/live-activity', [
            'device_token' => 'fcm-kid-phone',
            'activity_token' => 'abcdef0123456789',
        ])->assertStatus(422);
        $this->assertSame(1, LiveActivityToken::query()->count());
    }

    public function test_four_hours_before_midnight_the_countdown_is_started_once(): void
    {
        $this->travelToVilnius(20);
        $this->giveKidAWaitingStreak(5);
        $this->registerPhone();

        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        $messages = $this->liveActivityMessages();
        $this->assertCount(1, $messages);

        $message = $messages->first();
        $this->assertSame('fcm-kid-phone', $message['token']);
        $this->assertSame(self::START_TOKEN, $message['apns']['live_activity_token']);
        $this->assertSame('10', $message['apns']['headers']['apns-priority']);

        $midnight = Carbon::create(2026, 11, 12, 0, 0, 0, 'Europe/Vilnius')->timestamp;
        $aps = $message['apns']['payload']['aps'];
        $this->assertSame('start', $aps['event']);
        $this->assertSame('StreakActivityAttributes', $aps['attributes-type']);
        $this->assertSame(['streak' => 5, 'isSaved' => false], $aps['content-state']);
        // ActivityKit counts the attribute's date from 2001, APNs from 1970.
        $this->assertSame($midnight - 978307200, $aps['attributes']['endsAt']);
        $this->assertSame($midnight, $aps['stale-date']);
        $this->assertSame(1, $aps['input-push-token']);
        $this->assertSame(now()->timestamp, $aps['timestamp']);
        $this->assertStringContainsString('5 day streak', $aps['alert']['title']);
        $this->assertSame('4 hours left. Finish one goal to keep it.', $aps['alert']['body']);
    }

    public function test_no_countdown_at_other_hours_or_when_there_is_nothing_to_count(): void
    {
        // An hour early. (The streak is built after the clock is set: built
        // from the real date, its days collide with the test's "today".)
        $this->travelToVilnius(19);
        $this->giveKidAWaitingStreak(5);
        $this->registerPhone();

        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->assertCount(0, $this->liveActivityMessages());

        // Today's goal is already done.
        $this->travelToVilnius(20);
        DailyCompletion::query()->create([
            'user_id' => $this->kid->id,
            'completion_date' => now('Europe/Vilnius')->toDateString(),
            'goals_completed' => 1,
        ]);
        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->assertCount(0, $this->liveActivityMessages());
    }

    public function test_a_phone_that_already_shows_the_countdown_is_not_asked_again(): void
    {
        $this->travelToVilnius(20);
        $this->giveKidAWaitingStreak(5);
        $phone = $this->registerPhone();
        LiveActivityToken::query()->create([
            'user_device_token_id' => $phone->id,
            'activity' => LiveActivityToken::ACTIVITY_STREAK,
            'token' => self::ACTIVITY_TOKEN,
        ]);

        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        $this->assertCount(0, $this->liveActivityMessages());
        $this->assertSame(1, LiveActivityToken::query()->count());
    }

    public function test_no_countdown_without_a_start_token_or_with_reminders_off(): void
    {
        $this->travelToVilnius(20);
        $this->giveKidAWaitingStreak(5);
        $phone = $this->registerPhone(null);

        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->assertCount(0, $this->liveActivityMessages());

        Cache::forget("streak-live-activity:{$this->kid->id}:2026-11-11");
        $phone->update(['streak_activity_start_token' => self::START_TOKEN]);
        $this->kid->forceFill(['notification_prefs' => ['push_streak_reminder' => false]])->save();

        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->assertCount(0, $this->liveActivityMessages());
    }

    public function test_a_finished_goal_turns_the_countdown_safe_and_lets_it_go(): void
    {
        $this->travelToVilnius(21);
        $this->giveKidAWaitingStreak(5);
        $phone = $this->registerPhone();
        LiveActivityToken::query()->create([
            'user_device_token_id' => $phone->id,
            'activity' => LiveActivityToken::ACTIVITY_STREAK,
            'token' => self::ACTIVITY_TOKEN,
        ]);

        app(StreakService::class)->recordCompletion($this->kid);

        $messages = $this->liveActivityMessages();
        $this->assertCount(1, $messages);
        $message = $messages->first();
        $this->assertSame('fcm-kid-phone', $message['token']);
        $this->assertSame(self::ACTIVITY_TOKEN, $message['apns']['live_activity_token']);

        $aps = $message['apns']['payload']['aps'];
        $this->assertSame('end', $aps['event']);
        $this->assertSame(['streak' => 6, 'isSaved' => true], $aps['content-state']);
        $this->assertSame(now()->addMinutes(15)->timestamp, $aps['dismissal-date']);
        $this->assertSame(0, LiveActivityToken::query()->count());

        // A second goal the same evening has nothing left to end.
        app(StreakService::class)->recordCompletion($this->kid);
        $this->assertCount(1, $this->liveActivityMessages());
    }

    public function test_a_countdown_nobody_answered_is_taken_down_after_midnight(): void
    {
        $this->travelToVilnius(21);
        $this->giveKidAWaitingStreak(5);
        $phone = $this->registerPhone();
        LiveActivityToken::query()->create([
            'user_device_token_id' => $phone->id,
            'activity' => LiveActivityToken::ACTIVITY_STREAK,
            'token' => self::ACTIVITY_TOKEN,
        ]);

        // Still the same evening: it stays.
        $this->travelToVilnius(23);
        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->assertCount(0, $this->liveActivityMessages());

        $this->travelToVilnius(0, 12);
        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        $messages = $this->liveActivityMessages();
        $this->assertCount(1, $messages);
        $aps = $messages->first()['apns']['payload']['aps'];
        $this->assertSame('end', $aps['event']);
        $this->assertFalse($aps['content-state']['isSaved']);
        $this->assertSame(now()->timestamp, $aps['dismissal-date']);
        $this->assertSame(0, LiveActivityToken::query()->count());
    }

    public function test_a_phone_firebase_no_longer_knows_is_forgotten_with_its_activities(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['fcm.googleapis.com/*' => Http::response([
            'error' => ['details' => [['errorCode' => 'UNREGISTERED']]],
        ], 404)]);

        // The start is refused: the phone goes.
        $this->travelToVilnius(20);
        $this->giveKidAWaitingStreak(5);
        $this->registerPhone();
        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->assertSame(0, UserDeviceToken::query()->count());

        // The end is refused: the phone goes, and its activity with it.
        $phone = $this->registerPhone();
        LiveActivityToken::query()->create([
            'user_device_token_id' => $phone->id,
            'activity' => LiveActivityToken::ACTIVITY_STREAK,
            'token' => self::ACTIVITY_TOKEN,
        ]);
        app(StreakService::class)->recordCompletion($this->kid);
        $this->assertSame(0, UserDeviceToken::query()->count());
        $this->assertSame(0, LiveActivityToken::query()->count());
    }

    private function registerParentPhone(?string $startToken = 'b2c3d4e5f60718293a4b5c6d7e8f9001'): UserDeviceToken
    {
        return UserDeviceToken::query()->create([
            'user_id' => $this->parent->id,
            'token' => 'fcm-parent-phone',
            'platform' => 'ios',
            'app_version' => '2.0.0',
            'streak_activity_start_token' => $startToken,
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    private function plainPushesToParent()
    {
        return collect(Http::recorded())
            ->map(fn ($pair) => $pair[0]->data()['message'])
            ->filter(fn ($message) => $message['token'] === 'fcm-parent-phone' && ! isset($message['apns']['live_activity_token']))
            ->values();
    }

    public function test_the_parents_phone_counts_the_kids_streak_down_too(): void
    {
        $this->travelToVilnius(20);
        $this->kid->forceFill(['name' => 'Mike Lemon'])->save();
        $this->parent->forceFill(['last_locale' => 'en'])->save();
        // One day is enough for the countdown (the plain reminder waits for two).
        $this->giveKidAWaitingStreak(1);
        $this->registerParentPhone();

        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        $messages = $this->liveActivityMessages();
        $this->assertCount(1, $messages);
        $message = $messages->first();
        $this->assertSame('fcm-parent-phone', $message['token']);
        $this->assertSame('b2c3d4e5f60718293a4b5c6d7e8f9001', $message['apns']['live_activity_token']);

        $midnight = Carbon::create(2026, 11, 12, 0, 0, 0, 'Europe/Vilnius')->timestamp;
        $aps = $message['apns']['payload']['aps'];
        $this->assertSame('start', $aps['event']);
        $this->assertSame(['streak' => 1, 'isSaved' => false], $aps['content-state']);
        $this->assertSame(
            ['endsAt' => $midnight - 978307200, 'kidId' => $this->kid->id, 'kidName' => 'Mike'],
            $aps['attributes']
        );
        $this->assertStringContainsString('Streak could break', $aps['alert']['title']);
        $this->assertStringContainsString('Mike Lemon has not completed a goal today', $aps['alert']['body']);

        // The countdown's alert stands in for the plain reminder.
        $this->assertCount(0, $this->plainPushesToParent());
    }

    public function test_a_parent_without_the_countdown_still_gets_the_plain_reminder(): void
    {
        $this->travelToVilnius(20);
        $this->giveKidAWaitingStreak(5);
        $this->registerParentPhone(null);

        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        $this->assertCount(0, $this->liveActivityMessages());
        $this->assertCount(1, $this->plainPushesToParent());
    }

    public function test_no_countdown_for_a_parent_who_turned_streak_warnings_off(): void
    {
        $this->travelToVilnius(20);
        $this->giveKidAWaitingStreak(5);
        $this->registerParentPhone();
        $this->parent->forceFill(['notification_prefs' => ['push_parent_streak_risk' => false]])->save();

        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        $this->assertCount(0, $this->liveActivityMessages());
        $this->assertCount(0, $this->plainPushesToParent());
    }

    public function test_a_parent_reports_whose_countdown_is_running(): void
    {
        $this->registerParentPhone();
        $stranger = User::factory()->create([
            'role' => 'kid',
            'family_id' => Family::query()->create(['name' => 'Other Family'])->id,
            'username' => 'other-kid',
        ]);

        Sanctum::actingAs($this->parent);
        $this->postJson('/api/v1/device-tokens/live-activity', [
            'device_token' => 'fcm-parent-phone',
            'activity_token' => self::ACTIVITY_TOKEN,
            'kid_id' => $this->kid->id,
        ])->assertOk();
        $this->assertSame($this->kid->id, LiveActivityToken::query()->sole()->subject_user_id);

        $this->postJson('/api/v1/device-tokens/live-activity', [
            'device_token' => 'fcm-parent-phone',
            'activity_token' => 'abcdef0123456789',
            'kid_id' => $stranger->id,
        ])->assertStatus(422);
        $this->assertSame(1, LiveActivityToken::query()->count());

        // A phone that shows this kid's countdown already is not asked again.
        $this->travelToVilnius(20);
        $this->giveKidAWaitingStreak(5);
        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->assertCount(0, $this->liveActivityMessages());
    }

    public function test_the_kids_finished_goal_calms_the_parents_countdown(): void
    {
        $this->travelToVilnius(21);
        $this->giveKidAWaitingStreak(5);
        $phone = $this->registerParentPhone();
        LiveActivityToken::query()->create([
            'user_device_token_id' => $phone->id,
            'activity' => LiveActivityToken::ACTIVITY_STREAK,
            'subject_user_id' => $this->kid->id,
            'token' => self::ACTIVITY_TOKEN,
        ]);

        app(StreakService::class)->recordCompletion($this->kid);

        $messages = $this->liveActivityMessages();
        $this->assertCount(1, $messages);
        $this->assertSame('fcm-parent-phone', $messages->first()['token']);
        $this->assertSame(self::ACTIVITY_TOKEN, $messages->first()['apns']['live_activity_token']);
        $aps = $messages->first()['apns']['payload']['aps'];
        $this->assertSame('end', $aps['event']);
        $this->assertSame(['streak' => 6, 'isSaved' => true], $aps['content-state']);
        $this->assertSame(0, LiveActivityToken::query()->count());
    }

    public function test_the_parents_countdown_is_taken_down_after_the_kids_midnight(): void
    {
        $this->travelToVilnius(21);
        $this->giveKidAWaitingStreak(5);
        $phone = $this->registerParentPhone();
        LiveActivityToken::query()->create([
            'user_device_token_id' => $phone->id,
            'activity' => LiveActivityToken::ACTIVITY_STREAK,
            'subject_user_id' => $this->kid->id,
            'token' => self::ACTIVITY_TOKEN,
        ]);

        $this->travelToVilnius(23);
        $this->artisan('app:send-streak-reminders')->assertSuccessful();
        $this->assertCount(0, $this->liveActivityMessages());

        $this->travelToVilnius(0, 12);
        $this->artisan('app:send-streak-reminders')->assertSuccessful();

        $messages = $this->liveActivityMessages();
        $this->assertCount(1, $messages);
        $this->assertSame('end', $messages->first()['apns']['payload']['aps']['event']);
        $this->assertFalse($messages->first()['apns']['payload']['aps']['content-state']['isSaved']);
        $this->assertSame(0, LiveActivityToken::query()->count());
    }
}
