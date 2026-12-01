<?php

namespace Tests\Feature\Onboarding;

use App\Models\Award;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Services\FamilyGrowthReportService;
use App\Services\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FirstWinStepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['growth.owner_family_ids' => [], 'growth.test_family_ids' => []]);
    }

    public function test_creating_the_reward_opens_the_first_win_step_instead_of_the_dashboard(): void
    {
        [$parent, $kid] = $this->familyWithGoal();

        $this->actingAs($parent)
            ->post('/onboarding/award', ['title' => 'Movie night', 'price_lemo' => 10])
            ->assertRedirect(route('onboarding'));

        $this->actingAs($parent->fresh())
            ->get('/onboarding')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Index')
                ->where('currentStep', 4)
                ->where('completionSummary.child_name', $kid->name)
                ->where('completionSummary.goal_title', 'Read for 10 minutes')
                ->where('completionSummary.goal_target_lemo', 5)
                ->where('completionSummary.goal_status', Goal::STATUS_ACTIVE)
                ->where('completionSummary.award_price_lemo', 10)
            );
        $this->assertNull($parent->fresh()->onboarding_completed_at);
    }

    public function test_ticking_the_goal_off_together_pays_the_child_and_keeps_the_wizard_open(): void
    {
        [$parent, $kid, $goal] = $this->familyWithGoal(withAward: true);

        $this->actingAs($parent)
            ->post('/onboarding/first-win')
            ->assertRedirect(route('onboarding'));

        $this->assertSame(Goal::STATUS_COMPLETED, $goal->fresh()->status);
        $this->assertNotNull($goal->fresh()->completed_at);
        $this->assertSame(5, app(WalletService::class)->getBalance($kid->id));
        // Still in the wizard: the parent sees the result before the dashboard.
        $this->assertNull($parent->fresh()->onboarding_completed_at);
        $this->actingAs($parent->fresh())
            ->get('/onboarding')
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentStep', 4)
                ->where('completionSummary.goal_status', Goal::STATUS_COMPLETED)
            );

        // A second tap changes nothing.
        $this->actingAs($parent->fresh())->post('/onboarding/first-win')->assertRedirect(route('onboarding'));
        $this->assertSame(5, app(WalletService::class)->getBalance($kid->id));

        $this->actingAs($parent->fresh())->post('/onboarding/complete')->assertRedirect(route('dashboard'));
        $this->assertNotNull($parent->fresh()->onboarding_completed_at);
    }

    public function test_the_guided_completion_is_its_own_growth_event_and_not_family_activity(): void
    {
        [$parent, , $goal] = $this->familyWithGoal(withAward: true);

        $this->actingAs($parent)->post('/onboarding/first-win');

        $events = DB::table('family_growth_events')->where('family_id', $parent->family_id)->pluck('event')->all();
        $this->assertContains('onboarding_first_win', $events);
        $this->assertNotContains('goal_completed', $events);

        $this->travelTo(now()->addDays(2));
        $summary = app(FamilyGrowthReportService::class)
            ->build(CarbonImmutable::now('Europe/Vilnius')->startOfDay(), 'Europe/Vilnius')['views']['external']['summary'];
        $this->assertSame(1, $summary['onboarding_first_win']);
        $this->assertSame(0, $summary['goal_completed']);
        $this->assertSame(0, $summary['completions']);
        $this->assertSame(0, $summary['active7']);

        // A completion outside the wizard counts as before.
        $next = Goal::query()->create([
            'family_id' => $parent->family_id, 'child_id' => $goal->child_id, 'created_by' => $parent->id,
            'approved_by' => $parent->id, 'title' => 'Pack the school bag', 'target_lemo' => 5,
            'status' => Goal::STATUS_ACTIVE, 'approved_at' => now(),
        ]);
        $next->forceFill(['status' => Goal::STATUS_COMPLETED, 'completed_at' => now()])->save();
        $this->assertSame(1, DB::table('family_growth_events')
            ->where('family_id', $parent->family_id)->where('event', 'goal_completed')->count());
    }

    public function test_first_win_needs_a_reward_and_an_unfinished_onboarding(): void
    {
        // Without a reward the step is not reachable yet: nothing is completed.
        [$parent, $kid, $goal] = $this->familyWithGoal();
        $this->actingAs($parent)->post('/onboarding/first-win')->assertRedirect(route('onboarding'));
        $this->assertSame(Goal::STATUS_ACTIVE, $goal->fresh()->status);
        $this->assertSame(0, app(WalletService::class)->getBalance($kid->id));

        // After onboarding the route does not complete goals behind the family's back.
        [$doneParent, $doneKid, $doneGoal] = $this->familyWithGoal(withAward: true);
        $doneParent->forceFill(['onboarding_completed_at' => now()])->save();
        $this->actingAs($doneParent->fresh())->post('/onboarding/first-win')->assertRedirect(route('dashboard'));
        $this->assertSame(Goal::STATUS_ACTIVE, $doneGoal->fresh()->status);
        $this->assertSame(0, app(WalletService::class)->getBalance($doneKid->id));
    }

    public function test_kids_cannot_use_the_first_win_route(): void
    {
        [, $kid, $goal] = $this->familyWithGoal(withAward: true);

        $this->actingAs($kid)->post('/onboarding/first-win');

        $this->assertSame(Goal::STATUS_ACTIVE, $goal->fresh()->status);
    }

    /**
     * @return array{0: User, 1: User, 2: Goal}
     */
    private function familyWithGoal(bool $withAward = false): array
    {
        $family = Family::query()->create(['name' => 'First Win Family']);
        $parent = User::factory()->create([
            'role' => 'parent', 'family_id' => $family->id,
            'onboarding_completed_at' => null, 'onboarding_skipped_at' => null, 'onboarding_step' => 3,
        ]);
        $kid = User::factory()->create(['role' => 'kid', 'family_id' => $family->id]);
        $goal = Goal::query()->create([
            'family_id' => $family->id, 'child_id' => $kid->id, 'created_by' => $parent->id,
            'approved_by' => $parent->id, 'title' => 'Read for 10 minutes', 'target_lemo' => 5,
            'status' => Goal::STATUS_ACTIVE, 'approved_at' => now(),
        ]);
        if ($withAward) {
            Award::query()->create([
                'family_id' => $family->id, 'created_by' => $parent->id, 'title' => 'Movie night', 'price_lemo' => 10,
            ]);
        }

        return [$parent, $kid, $goal];
    }
}
