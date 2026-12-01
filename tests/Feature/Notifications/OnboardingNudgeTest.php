<?php

namespace Tests\Feature\Notifications;

use App\Models\Family;
use App\Models\User;
use App\Notifications\OnboardingNudgeNotification;
use App\Services\FirebasePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OnboardingNudgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        // Fix the clock before anything is created: the helpers age records relative
        // to now(), so travelling afterwards would shift every age under them.
        $this->travelTo(Carbon::parse('2026-09-18 10:00:00', 'Europe/Vilnius'));
    }

    public function test_family_without_a_child_is_told_to_add_one(): void
    {
        $push = $this->fakePush();
        $parent = $this->newFamilyParent(hoursAgo: 25);

        $this->runNudges();

        $this->assertSame('no_child', $push->lastState);
        $this->assertSame(1, $parent->fresh()->onboarding_nudge_step);
    }

    public function test_family_with_a_child_but_no_goal_is_told_to_agree_on_one(): void
    {
        $push = $this->fakePush();
        $parent = $this->newFamilyParent(hoursAgo: 25);
        $this->growthEvent($parent, 'child_created');

        $this->runNudges();

        $this->assertSame('no_goal', $push->lastState);
    }

    public function test_family_with_a_goal_but_no_completion_is_told_to_mark_it(): void
    {
        $push = $this->fakePush();
        $parent = $this->newFamilyParent(hoursAgo: 25);
        $this->growthEvent($parent, 'child_created');
        $this->growthEvent($parent, 'goal_created');

        $this->runNudges();

        $this->assertSame('no_completion', $push->lastState);
    }

    public function test_activated_family_is_never_nudged(): void
    {
        $push = $this->fakePush();
        $parent = $this->newFamilyParent(hoursAgo: 25);
        $this->growthEvent($parent, 'child_created');
        $this->growthEvent($parent, 'goal_created');
        $this->growthEvent($parent, 'goal_completed');

        $this->runNudges();

        $this->assertSame(0, $push->calls);
        $this->assertSame(1, $parent->fresh()->onboarding_nudge_step,
            'step still advances so the family is not re-checked every run');
    }

    public function test_family_younger_than_the_first_checkpoint_is_left_alone(): void
    {
        $push = $this->fakePush();
        $this->newFamilyParent(hoursAgo: 5);

        $this->runNudges();

        $this->assertSame(0, $push->calls);
    }

    public function test_second_checkpoint_sends_a_second_nudge_and_no_more(): void
    {
        $push = $this->fakePush();
        $parent = $this->newFamilyParent(hoursAgo: 25);

        $this->runNudges();
        $this->assertSame(1, $push->calls);

        // Same day, still one checkpoint due: nothing new.
        $this->runNudges();
        $this->assertSame(1, $push->calls);

        $this->agefamily($parent, hoursAgo: 49);
        $this->runNudges();
        $this->assertSame(2, $push->calls);
        $this->assertSame(2, $parent->fresh()->onboarding_nudge_step);

        // Past the second checkpoint there is nothing left to send.
        $this->agefamily($parent, hoursAgo: 60);
        $this->runNudges();
        $this->assertSame(2, $push->calls);
    }

    public function test_family_past_the_window_is_left_to_the_reengagement_flow(): void
    {
        $push = $this->fakePush();
        $this->newFamilyParent(hoursAgo: 80);

        $this->runNudges();

        $this->assertSame(0, $push->calls);
    }

    public function test_nothing_is_sent_at_night(): void
    {
        $push = $this->fakePush();
        $this->newFamilyParent(hoursAgo: 25);

        $this->travelTo(Carbon::parse('2026-09-19 04:00:00', 'Europe/Vilnius'));
        $this->artisan('onboarding-nudges:send')->assertSuccessful();

        $this->assertSame(0, $push->calls);
    }

    public function test_parent_without_a_device_token_gets_an_email_instead(): void
    {
        $this->fakePush();
        $parent = $this->newFamilyParent(hoursAgo: 25, withDeviceToken: false);

        $this->runNudges();

        Notification::assertSentTo($parent, OnboardingNudgeNotification::class,
            fn ($notification) => $notification->state === 'no_child');
    }

    public function test_parent_who_turned_the_nudge_off_is_skipped(): void
    {
        $push = $this->fakePush();
        $parent = $this->newFamilyParent(hoursAgo: 25);
        $parent->forceFill(['notification_prefs' => [
            'push_onboarding_nudge' => false,
            'onboarding_nudge' => false,
        ]])->save();

        $this->runNudges();

        $this->assertSame(0, $push->calls);
        Notification::assertNothingSent();
    }

    private function runNudges(): void
    {
        $this->artisan('onboarding-nudges:send')->assertSuccessful();
    }

    private function fakePush(): FirebasePushService
    {
        $fake = new class extends FirebasePushService
        {
            public int $calls = 0;

            public ?string $lastState = null;

            public function sendOnboardingNudge(User $parent, string $state, string $path): void
            {
                $this->calls++;
                $this->lastState = $state;
            }
        };

        $this->app->instance(FirebasePushService::class, $fake);

        return $fake;
    }

    private function newFamilyParent(int $hoursAgo, bool $withDeviceToken = true): User
    {
        $family = Family::create(['name' => 'Nauja šeima', 'default_locale' => 'lt']);
        $family->forceFill(['created_at' => now()->subHours($hoursAgo)])->saveQuietly();

        $parent = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'parent',
            'timezone' => 'Europe/Vilnius',
        ]);

        if ($withDeviceToken) {
            DB::table('user_device_tokens')->insert([
                'user_id' => $parent->id,
                'token' => 'test-token-'.$parent->id,
                'platform' => 'ios',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $parent;
    }

    private function agefamily(User $parent, int $hoursAgo): void
    {
        DB::table('families')->where('id', $parent->family_id)
            ->update(['created_at' => now()->subHours($hoursAgo)]);
    }

    private function growthEvent(User $parent, string $event): void
    {
        DB::table('family_growth_events')->insert([
            'family_id' => $parent->family_id,
            'event' => $event,
            'subject_type' => 'test',
            'subject_id' => 1,
            'occurred_at' => now(),
            'provenance' => 'live',
            'event_key' => hash('sha256', $parent->family_id.$event.uniqid()),
            'created_at' => now(),
        ]);
    }
}
