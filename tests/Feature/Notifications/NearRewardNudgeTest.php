<?php

namespace Tests\Feature\Notifications;

use App\Models\Award;
use App\Models\Family;
use App\Models\ProductMomentImpression;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\NearRewardNotification;
use App\Services\FirebasePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NearRewardNudgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        // Inside the afternoon send window, fixed so the suite does not depend on
        // the real clock.
        $this->travelTo(Carbon::parse('2026-09-24 17:00:00', 'Europe/Vilnius'));
    }

    public function test_kid_within_reach_gets_the_nudge(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $this->award($parent, 'PlayStation valanda', price: 50);
        $this->giveLemo($kid, 45);

        $this->runNudges();

        $this->assertSame(1, $push->calls);
        $this->assertSame($kid->id, $push->lastUserId);
        $this->assertSame(5, $push->lastCandidate['remaining_lemo']);
        $this->assertSame('PlayStation valanda', $push->lastCandidate['award_title']);
    }

    public function test_kid_far_from_the_reward_is_not_nudged(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $this->award($parent, 'PlayStation valanda', price: 50);
        $this->giveLemo($kid, 20);

        $this->runNudges();

        $this->assertSame(0, $push->calls, 'below the same 80 percent threshold the dashboard uses');
    }

    public function test_kid_who_can_already_redeem_is_told_so(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $this->award($parent, 'PlayStation valanda', price: 50);
        $this->giveLemo($kid, 50);

        $this->runNudges();

        $this->assertSame(1, $push->calls);
        $this->assertSame($kid->id, $push->lastUserId);
        $this->assertTrue($push->lastCandidate['can_redeem'],
            'a child sitting on enough Lemo is the one nobody was telling');
    }

    public function test_being_able_to_redeem_wins_over_being_close(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $this->award($parent, 'Ledų porcija', price: 20);
        $this->giveLemo($kid, 20);

        $this->runNudges();

        $this->assertTrue($push->lastCandidate['can_redeem']);
        $this->assertSame(0, $push->lastCandidate['remaining_lemo']);
    }

    public function test_the_two_states_are_tracked_separately(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $award = $this->award($parent, 'Ledų porcija', price: 30);
        $this->giveLemo($kid, 27);

        $this->runNudges();
        $this->assertSame(1, $push->calls, 'first the almost there nudge');

        $this->giveLemo($kid, 3);
        $this->runNudges();

        $this->assertSame(2, $push->calls, 'reaching the goal deserves its own message');
        $this->assertTrue($push->lastCandidate['can_redeem']);
    }

    public function test_parents_are_told_when_the_kid_has_no_device(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers(kidHasDevice: false);
        $this->award($parent, 'Ledų porcija', price: 30);
        $this->giveLemo($kid, 27);

        $this->runNudges();

        $this->assertSame(1, $push->calls);
        $this->assertSame($parent->id, $push->lastUserId);
    }

    public function test_the_same_reward_is_only_nudged_once(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $this->award($parent, 'Ledų porcija', price: 30);
        $this->giveLemo($kid, 27);

        $this->runNudges();
        $this->runNudges();

        $this->assertSame(1, $push->calls);
    }

    public function test_reward_already_shown_on_the_dashboard_is_not_pushed(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $award = $this->award($parent, 'Ledų porcija', price: 30);
        $this->giveLemo($kid, 27);

        $subjectKey = "kid:{$kid->id}:award:{$award->id}";
        ProductMomentImpression::create([
            'family_id' => $parent->family_id,
            'audience_key' => "kid:{$kid->id}",
            'moment_type' => 'near_reward',
            'subject_key' => $subjectKey,
            'fingerprint' => ProductMomentImpression::fingerprint(
                (int) $parent->family_id, "kid:{$kid->id}", 'near_reward', $subjectKey
            ),
            'shown_at' => now(),
        ]);

        $this->runNudges();

        $this->assertSame(0, $push->calls, 'the family already saw this moment on screen');
    }

    public function test_nothing_is_sent_outside_the_afternoon_window(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $this->award($parent, 'Ledų porcija', price: 30);
        $this->giveLemo($kid, 27);

        $this->travelTo(Carbon::parse('2026-09-25 08:00:00', 'Europe/Vilnius'));
        $this->artisan('near-reward:send')->assertSuccessful();

        $this->assertSame(0, $push->calls);
    }

    public function test_kid_who_turned_the_nudge_off_falls_back_to_parents(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers();
        $kid->forceFill(['notification_prefs' => ['push_near_reward' => false]])->save();
        $this->award($parent, 'Ledų porcija', price: 30);
        $this->giveLemo($kid, 27);

        $this->runNudges();

        $this->assertSame(1, $push->calls);
        $this->assertSame($parent->id, $push->lastUserId);
    }

    public function test_parent_gets_an_email_when_nobody_has_a_device(): void
    {
        $push = $this->fakePush();
        [$parent, $kid] = $this->familyUsers(kidHasDevice: false, parentHasDevice: false);
        $this->award($parent, 'Ledų porcija', price: 30);
        $this->giveLemo($kid, 27);

        $this->runNudges();

        $this->assertSame(0, $push->calls);
        Notification::assertSentTo($parent, NearRewardNotification::class,
            fn ($notification) => $notification->candidate['remaining_lemo'] === 3);
        Notification::assertNotSentTo($kid, NearRewardNotification::class);
    }

    public function test_child_is_never_e_mailed_about_a_reward(): void
    {
        $this->fakePush();
        [$parent, $kid] = $this->familyUsers(kidHasDevice: false);
        $this->award($parent, 'Ledų porcija', price: 30);
        $this->giveLemo($kid, 27);

        $this->runNudges();

        Notification::assertNotSentTo($kid, NearRewardNotification::class);
    }

    private function runNudges(): void
    {
        $this->artisan('near-reward:send')->assertSuccessful();
    }

    private function fakePush(): FirebasePushService
    {
        $fake = new class extends FirebasePushService
        {
            public int $calls = 0;

            public ?int $lastUserId = null;

            public array $lastCandidate = [];

            public function sendNearReward(User $user, array $candidate): void
            {
                $this->calls++;
                $this->lastUserId = $user->id;
                $this->lastCandidate = $candidate;
            }
        };

        $this->app->instance(FirebasePushService::class, $fake);

        return $fake;
    }

    /** @return array{0: User, 1: User} */
    private function familyUsers(bool $kidHasDevice = true, bool $parentHasDevice = true): array
    {
        $family = Family::create(['name' => 'Testų šeima', 'default_locale' => 'lt']);

        $parent = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'parent',
            'timezone' => 'Europe/Vilnius',
        ]);
        if ($parentHasDevice) {
            $this->deviceToken($parent);
        }

        $kid = User::factory()->create([
            'family_id' => $family->id,
            'role' => 'kid',
            'timezone' => 'Europe/Vilnius',
        ]);

        if ($kidHasDevice) {
            $this->deviceToken($kid);
        }

        return [$parent, $kid];
    }

    private function deviceToken(User $user): void
    {
        DB::table('user_device_tokens')->insert([
            'user_id' => $user->id,
            'token' => 'test-token-'.$user->id,
            'platform' => 'ios',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function award(User $parent, string $title, int $price): Award
    {
        return Award::create([
            'family_id' => $parent->family_id,
            'title' => $title,
            'price_lemo' => $price,
            'created_by' => $parent->id,
        ]);
    }

    private function giveLemo(User $kid, int $amount): void
    {
        WalletTransaction::create([
            'user_id' => $kid->id,
            'amount' => $amount,
            'type' => 'credit',
            'description' => 'test',
        ]);
    }
}
