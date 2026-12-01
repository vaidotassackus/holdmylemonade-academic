<?php

namespace Tests\Feature\Notifications;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Notifications\PendingApprovalsNotification;
use App\Services\FirebasePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PendingApprovalReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        // Fix the clock before anything is created. The helpers age records relative
        // to now(), so travelling afterwards would shift every age under them, and a
        // clock left at the real date makes the suite fail once the day rolls over.
        $this->travelTo(Carbon::parse('2026-09-17 19:05:00', 'Europe/Vilnius'));
    }

    public function test_parent_is_reminded_about_goal_stuck_awaiting_approval(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $this->pendingGoal($parent, $kid, 'Sutvarkyti kambarį', hoursAgo: 30);

        $this->runAtEvening();

        $this->assertSame(1, $push->calls);
        $this->assertSame(1, $push->lastCount);
        $this->assertSame('Sutvarkyti kambarį', $push->lastSample);
        $this->assertNotNull($parent->fresh()->last_approval_reminder_at);
    }

    public function test_goals_submissions_and_redemptions_are_counted_in_one_push(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $this->pendingGoal($parent, $kid, 'Pasikloti lovą', hoursAgo: 30);
        $this->pendingGoal($parent, $kid, 'Paskaityti 15 min', hoursAgo: 28);
        $this->pendingRedemption($parent, $kid, hoursAgo: 26);

        $this->runAtEvening();

        $this->assertSame(1, $push->calls, 'a parent gets one consolidated push, not one per item');
        $this->assertSame(3, $push->lastCount);
    }

    public function test_redemption_alone_still_produces_a_reminder(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $this->pendingRedemption($parent, $kid, hoursAgo: 26);

        $this->runAtEvening();

        $this->assertSame(1, $push->calls);
        $this->assertSame(1, $push->lastCount);
        $this->assertSame('Ledų porcija', $push->lastSample);
    }

    public function test_fresh_item_is_not_reminded_because_the_event_push_just_fired(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $this->pendingGoal($parent, $kid, 'Ką tik pasiūlytas', hoursAgo: 1);

        $this->runAtEvening();

        $this->assertSame(0, $push->calls);
    }

    public function test_long_abandoned_request_is_left_to_the_reengagement_flow(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $this->pendingGoal($parent, $kid, 'Pasiūlyta prieš mėnesį', hoursAgo: 24 * 40);

        $this->runAtEvening();

        $this->assertSame(0, $push->calls);
    }

    public function test_request_just_inside_the_two_week_window_is_still_reminded(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $this->pendingGoal($parent, $kid, 'Prieš 13 dienų', hoursAgo: 24 * 13);

        $this->runAtEvening();

        $this->assertSame(1, $push->calls);
    }

    public function test_approved_goal_is_not_reminded(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $goal = $this->pendingGoal($parent, $kid, 'Jau patvirtintas', hoursAgo: 30);
        $goal->update(['status' => Goal::STATUS_ACTIVE, 'approved_by' => $parent->id, 'approved_at' => now()]);

        $this->runAtEvening();

        $this->assertSame(0, $push->calls);
    }

    public function test_reminder_is_sent_once_per_day(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $this->pendingGoal($parent, $kid, 'Sutvarkyti kambarį', hoursAgo: 30);

        $this->runAtEvening();
        $this->artisan('approval-reminders:send')->assertSuccessful();

        $this->assertSame(1, $push->calls);
    }

    public function test_nothing_is_sent_outside_the_evening_window(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();

        $this->pendingGoal($parent, $kid, 'Sutvarkyti kambarį', hoursAgo: 30);

        $this->travelTo(Carbon::parse('2026-09-18 03:00:00', 'Europe/Vilnius'));
        $this->artisan('approval-reminders:send')->assertSuccessful();

        $this->assertSame(0, $push->calls);
    }

    public function test_parent_who_turned_the_reminder_off_is_skipped(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $parent->forceFill(['notification_prefs' => ['push_pending_approvals' => false]])->save();

        $this->pendingGoal($parent, $kid, 'Sutvarkyti kambarį', hoursAgo: 30);

        $this->runAtEvening();

        $this->assertSame(0, $push->calls);
    }

    public function test_other_family_stalled_items_do_not_leak(): void
    {
        $push = $this->fakePush();
        [$parent] = $this->familyUsers();
        [$otherParent, $otherKid] = $this->familyUsers();

        $this->pendingGoal($otherParent, $otherKid, 'Kitos šeimos tikslas', hoursAgo: 30);

        $this->runAtEvening();

        $this->assertSame(1, $push->calls, 'only the family that actually has stalled items is notified');
        $this->assertSame($otherParent->id, $push->lastParentId);
        $this->assertNull($parent->fresh()->last_approval_reminder_at);
    }

    public function test_parent_without_a_device_token_gets_an_email_instead(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers(withDeviceToken: false);

        $this->pendingGoal($parent, $kid, 'Sutvarkyti kambarį', hoursAgo: 30);

        $this->runAtEvening();

        $this->assertSame(0, $push->calls);
        Notification::assertSentTo($parent, PendingApprovalsNotification::class,
            fn ($notification) => $notification->pendingCount === 1);
    }

    private function runAtEvening(): void
    {
        $this->artisan('approval-reminders:send')->assertSuccessful();
    }

    private function fakePush(): FirebasePushService
    {
        $fake = new class extends FirebasePushService
        {
            public int $calls = 0;

            public int $lastCount = 0;

            public ?string $lastSample = null;

            public ?int $lastParentId = null;

            public function sendPendingApprovalsReminder(User $parent, int $pendingCount, ?string $sampleTitle = null): void
            {
                $this->calls++;
                $this->lastCount = $pendingCount;
                $this->lastSample = $sampleTitle;
                $this->lastParentId = $parent->id;
            }
        };

        $this->app->instance(FirebasePushService::class, $fake);

        return $fake;
    }

    /** @return array{0: User, 1: User} */
    private function familyUsers(bool $withDeviceToken = true): array
    {
        $family = Family::create(['name' => 'Testų šeima', 'default_locale' => 'lt']);

        $parent = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'parent',
            'timezone' => 'Europe/Vilnius',
            'onboarding_completed_at' => now(),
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

        $kid = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'kid',
        ]);

        return [$parent, $kid];
    }

    private function pendingGoal(User $parent, User $kid, string $title, int $hoursAgo): Goal
    {
        $goal = Goal::create([
            'family_id' => $parent->family_id,
            'child_id' => $kid->id,
            'title' => $title,
            'target_lemo' => 10,
            'progress_lemo' => 0,
            'status' => Goal::STATUS_PENDING,
            'created_by' => $kid->id,
        ]);

        // created_at is not mass assignable, so age it after the insert.
        $goal->forceFill(['created_at' => now()->subHours($hoursAgo)])->saveQuietly();

        return $goal;
    }

    private function pendingRedemption(User $parent, User $kid, int $hoursAgo): AwardRedemption
    {
        $award = Award::create([
            'family_id' => $parent->family_id,
            'title' => 'Ledų porcija',
            'price_lemo' => 30,
            'created_by' => $parent->id,
        ]);

        $redemption = AwardRedemption::create([
            'award_id' => $award->id,
            'award_title' => $award->title,
            'award_price_lemo' => $award->price_lemo,
            'child_id' => $kid->id,
            'family_id' => $parent->family_id,
            'status' => 'pending',
        ]);

        $redemption->forceFill(['created_at' => now()->subHours($hoursAgo)])->saveQuietly();

        return $redemption;
    }
}
