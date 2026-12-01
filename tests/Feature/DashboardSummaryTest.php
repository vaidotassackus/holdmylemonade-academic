<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\AwardSavingGoal;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WeeklyGoalRanking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_dashboard_summary_returns_expected_counts(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);

        $family = Family::query()->create(['name' => 'Summary Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Active goal',
            'target_lemo' => 10,
            'status' => 'active',
            'created_by' => $parent->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Pending goal',
            'target_lemo' => 10,
            'status' => 'pending',
            'created_by' => $parent->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Completed this week',
            'target_lemo' => 10,
            'status' => 'completed',
            'created_by' => $parent->id,
            'completed_at' => now()->subDays(2),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Completed old',
            'target_lemo' => 10,
            'status' => 'completed',
            'created_by' => $parent->id,
            'completed_at' => now()->subDays(10),
        ]);

        $activeAward = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Movie night',
            'price_lemo' => 30,
            'created_by' => $parent->id,
        ]);

        if (Schema::hasColumn('awards', 'consumed_at')) {
            $consumedAward = Award::query()->create([
                'family_id' => $family->id,
                'title' => 'Consumed',
                'price_lemo' => 15,
                'created_by' => $parent->id,
            ]);

            Award::query()->whereKey($consumedAward->id)->update(['consumed_at' => now()]);
        }

        AwardRedemption::query()->create([
            'award_id' => $activeAward->id,
            'child_id' => $kid->id,
            'family_id' => $family->id,
            'status' => 'pending',
        ]);

        AwardRedemption::query()->create([
            'award_id' => $activeAward->id,
            'child_id' => $kid->id,
            'family_id' => $family->id,
            'status' => 'approved',
        ]);

        $response = $this->actingAs($parent)->getJson('/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('goals.open', 1)
            ->assertJsonPath('goals.pending', 1)
            ->assertJsonPath('pending_previews.goals.0.title', 'Pending goal')
            ->assertJsonPath('pending_previews.awards.0.kind', 'redemption')
            ->assertJsonPath('goals.done_this_week', 1)
            ->assertJsonPath('goals.done_today', 0)
            ->assertJsonPath('goals.completed_total', 2)
            ->assertJsonPath('awards.approved_count', 1)
            ->assertJsonPath('awards.pending_redemptions', 1)
            ->assertJsonPath('awards.redeemed_count', 1)
            ->assertJsonPath('today.active_count', 1)
            ->assertJsonPath('today.completed_total', 2)
            ->assertJsonPath('today.goals.0.title', 'Active goal')
            ->assertJsonPath('today.reward_progress.award_title', 'Movie night')
            ->assertJsonPath('today.reward_progress.child_name', $kid->name)
            ->assertJsonPath('today.reward_progress.is_saving_goal', false)
            ->assertJsonPath('today.first_win_ready', false);

        $this->assertNotNull($response->json('goals.latest_update_at'));
        $this->assertNotNull($response->json('awards.latest_update_at'));
    }

    public function test_kid_dashboard_summary_hides_awards_and_filters_goals_to_current_kid(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);
        config(['services.weekly_goal_rankings.timezone' => 'Europe/Vilnius']);

        $family = Family::query()->create(['name' => 'Kids Family']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        $otherKid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Kid active',
            'target_lemo' => 10,
            'status' => 'active',
            'created_by' => $parent->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Kid completed',
            'target_lemo' => 10,
            'status' => 'completed',
            'created_by' => $parent->id,
            'completed_at' => now()->subDay(),
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $otherKid->id,
            'title' => 'Other kid active',
            'target_lemo' => 10,
            'status' => 'active',
            'created_by' => $parent->id,
        ]);

        $award = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Family award',
            'price_lemo' => 20,
            'created_by' => $parent->id,
        ]);

        AwardRedemption::query()->create([
            'award_id' => $award->id,
            'child_id' => $kid->id,
            'family_id' => $family->id,
            'status' => 'pending',
        ]);

        WeeklyGoalRanking::query()->create([
            'week_start_date' => now('Europe/Vilnius')->subDays(6)->startOfDay()->toDateString(),
            'week_end_date' => now('Europe/Vilnius')->endOfDay()->toDateString(),
            'user_id' => $kid->id,
            'family_id' => $family->id,
            'completed_goals_count' => 4,
            'rank' => 7,
            'participants_count' => 123,
            'generated_at' => now(),
        ]);

        $response = $this->actingAs($kid)->getJson('/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('goals.open', 1)
            ->assertJsonPath('goals.pending', 0)
            ->assertJsonPath('goals.done_this_week', 1)
            ->assertJsonPath('awards.approved_count', 0)
            ->assertJsonPath('awards.pending_redemptions', 0)
            ->assertJsonPath('awards.latest_update_at', null)
            ->assertJsonPath('today.active_count', 1)
            ->assertJsonPath('today.goals.0.title', 'Kid active')
            ->assertJsonPath('global_weekly_rank.rank', 7)
            ->assertJsonPath('global_weekly_rank.completed_goals_count', 4)
            ->assertJsonPath('global_weekly_rank.participants_count', 123);
    }

    public function test_parent_today_summary_balances_goal_preview_and_returns_rewards_for_each_kid(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);

        $family = Family::query()->create(['name' => 'Balanced Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $vakaris = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'name' => 'Vakaris',
            'avatar_path' => 'avatars/vakaris.jpg',
        ]);
        $vilma = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'name' => 'Vilma',
            'avatar_path' => 'avatars/vilma.jpg',
        ]);

        foreach (range(1, 12) as $number) {
            Goal::query()->create([
                'family_id' => $family->id,
                'child_id' => $vilma->id,
                'title' => "Vilma goal {$number}",
                'target_lemo' => 2,
                'status' => Goal::STATUS_ACTIVE,
                'created_by' => $parent->id,
            ]);
        }

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $vakaris->id,
            'title' => 'Vakaris only goal',
            'target_lemo' => 2,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
        ]);

        Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Ice cream',
            'price_lemo' => 10,
            'created_by' => $parent->id,
        ]);

        WalletTransaction::query()->create([
            'user_id' => $vakaris->id,
            'amount' => 2,
            'reason' => 'Goal completion',
            'created_by' => $parent->id,
        ]);
        WalletTransaction::query()->create([
            'user_id' => $vilma->id,
            'amount' => 8,
            'reason' => 'Goal completion',
            'created_by' => $parent->id,
        ]);

        $response = $this->actingAs($parent)->getJson('/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('today.active_count', 13)
            ->assertJsonCount(8, 'today.goals')
            ->assertJsonCount(2, 'today.reward_progresses')
            ->assertJsonPath('today.reward_progress.child_name', 'Vilma');

        $previewKids = collect($response->json('today.goals'))
            ->pluck('child_name')
            ->unique()
            ->values()
            ->all();
        $rewardKids = collect($response->json('today.reward_progresses'))
            ->pluck('child_name')
            ->values()
            ->all();
        $goalAvatars = collect($response->json('today.goals'))
            ->pluck('child_avatar_url', 'child_name');
        $rewardAvatars = collect($response->json('today.reward_progresses'))
            ->pluck('child_avatar_url', 'child_name');

        $this->assertEqualsCanonicalizing(['Vakaris', 'Vilma'], $previewKids);
        $this->assertSame(['Vakaris', 'Vilma'], $rewardKids);
        $this->assertStringEndsWith('/family-media/avatars/vakaris.jpg', $goalAvatars->get('Vakaris'));
        $this->assertStringEndsWith('/family-media/avatars/vilma.jpg', $goalAvatars->get('Vilma'));
        $this->assertStringEndsWith('/family-media/avatars/vakaris.jpg', $rewardAvatars->get('Vakaris'));
        $this->assertStringEndsWith('/family-media/avatars/vilma.jpg', $rewardAvatars->get('Vilma'));
    }

    public function test_parent_today_summary_uses_each_kids_eligible_reward(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);

        $family = Family::query()->create(['name' => 'Targeted Rewards Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $adele = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'name' => 'Adele',
        ]);
        $ben = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'name' => 'Ben',
        ]);

        $adeleAward = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Adele reward',
            'price_lemo' => 5,
            'created_by' => $parent->id,
        ]);
        $adeleAward->recipients()->sync([$adele->id]);

        $benAward = Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Ben reward',
            'price_lemo' => 8,
            'created_by' => $parent->id,
        ]);
        $benAward->recipients()->sync([$ben->id]);

        AwardSavingGoal::query()->create([
            'family_id' => $family->id,
            'child_id' => $adele->id,
            'award_id' => $adeleAward->id,
        ]);
        AwardSavingGoal::query()->create([
            'family_id' => $family->id,
            'child_id' => $ben->id,
            'award_id' => $benAward->id,
        ]);

        $response = $this->actingAs($parent)->getJson('/dashboard/summary');

        $response->assertOk()
            ->assertJsonCount(2, 'today.reward_progresses');

        $progresses = collect($response->json('today.reward_progresses'))
            ->keyBy('child_name');

        $this->assertSame('Adele reward', $progresses->get('Adele')['award_title']);
        $this->assertSame('Ben reward', $progresses->get('Ben')['award_title']);
        $this->assertTrue($progresses->get('Adele')['is_saving_goal']);
        $this->assertTrue($progresses->get('Ben')['is_saving_goal']);
    }

    public function test_parent_today_summary_keeps_all_five_kids_in_the_goal_preview(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);

        $family = Family::query()->create(['name' => 'Five Kids Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kids = collect(['Austėja', 'Benas', 'Emilija', 'Jonas', 'Luknė'])
            ->map(fn (string $name) => User::factory()->create([
                'role' => 'kid',
                'family_id' => $family->id,
                'name' => $name,
            ]));

        $kids->each(function (User $kid) use ($family, $parent): void {
            foreach (range(1, 2) as $number) {
                Goal::query()->create([
                    'family_id' => $family->id,
                    'child_id' => $kid->id,
                    'title' => "{$kid->name} goal {$number}",
                    'target_lemo' => 2,
                    'status' => Goal::STATUS_ACTIVE,
                    'created_by' => $parent->id,
                ]);
            }
        });

        $response = $this->actingAs($parent)->getJson('/dashboard/summary');

        $response->assertOk()
            ->assertJsonPath('today.active_count', 10)
            ->assertJsonCount(8, 'today.goals');

        $previewKids = collect($response->json('today.goals'))
            ->pluck('child_id')
            ->countBy();

        $this->assertCount(5, $previewKids);
        $kids->each(fn (User $kid) => $this->assertTrue($previewKids->has($kid->id)));
    }

    public function test_dashboard_marks_first_family_win_ready_when_goal_and_reward_exist(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);

        $family = Family::query()->create(['name' => 'First Win Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'name' => 'Mila',
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Make the bed',
            'target_lemo' => 5,
            'status' => Goal::STATUS_ACTIVE,
            'created_by' => $parent->id,
        ]);

        Award::query()->create([
            'family_id' => $family->id,
            'title' => 'Choose dessert',
            'price_lemo' => 10,
            'created_by' => $parent->id,
        ]);

        $this->actingAs($parent)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('today.first_win_ready', true)
            ->assertJsonPath('today.completed_total', 0)
            ->assertJsonPath('today.goals.0.title', 'Make the bed')
            ->assertJsonPath('today.reward_progress.award_title', 'Choose dessert')
            ->assertJsonPath('today.reward_progress.remaining_lemo', 10);

        WalletTransaction::query()->create([
            'user_id' => $kid->id,
            'amount' => 5,
            'reason' => 'Historical goal completion',
            'created_by' => $kid->id,
            'meta' => ['type' => 'goal_completion'],
        ]);

        $this->actingAs($parent)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('today.first_win_ready', false);
    }

    public function test_dashboard_page_shares_current_kid_weekly_rank(): void
    {
        config(['services.weekly_goal_rankings.timezone' => 'Europe/Vilnius']);

        $family = Family::query()->create(['name' => 'Rank Share Family']);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        WeeklyGoalRanking::query()->create([
            'week_start_date' => now('Europe/Vilnius')->subDays(6)->startOfDay()->toDateString(),
            'week_end_date' => now('Europe/Vilnius')->endOfDay()->toDateString(),
            'user_id' => $kid->id,
            'family_id' => $family->id,
            'completed_goals_count' => 8,
            'rank' => 5,
            'participants_count' => 88,
            'generated_at' => now(),
        ]);

        $this->actingAs($kid)
            ->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('auth.user.global_weekly_rank.rank', 5)
                ->where('auth.user.global_weekly_rank.completed_goals_count', 8)
            );
    }

    public function test_dashboard_page_shares_latest_available_rolling_rank(): void
    {
        config(['services.weekly_goal_rankings.timezone' => 'Europe/Vilnius']);

        $family = Family::query()->create(['name' => 'Latest Rank Family']);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        WeeklyGoalRanking::query()->create([
            'week_start_date' => '2026-06-03',
            'week_end_date' => '2026-06-09',
            'user_id' => $kid->id,
            'family_id' => $family->id,
            'completed_goals_count' => 3,
            'rank' => 9,
            'participants_count' => 80,
            'generated_at' => now()->subDay(),
        ]);

        WeeklyGoalRanking::query()->create([
            'week_start_date' => '2026-06-04',
            'week_end_date' => '2026-06-10',
            'user_id' => $kid->id,
            'family_id' => $family->id,
            'completed_goals_count' => 8,
            'rank' => 5,
            'participants_count' => 88,
            'generated_at' => now(),
        ]);

        $this->actingAs($kid)
            ->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('auth.user.global_weekly_rank.rank', 5)
                ->where('auth.user.global_weekly_rank.completed_goals_count', 8)
                ->where('auth.user.global_weekly_rank.week_start_date', '2026-06-04')
                ->where('auth.user.global_weekly_rank.week_end_date', '2026-06-10')
            );
    }

    public function test_family_summary_shares_kid_weekly_rank(): void
    {
        config(['services.weekly_goal_rankings.timezone' => 'Europe/Vilnius']);

        $family = Family::query()->create(['name' => 'Family Rank Summary']);

        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);

        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
            'name' => 'Vilma',
        ]);

        WeeklyGoalRanking::query()->create([
            'week_start_date' => now('Europe/Vilnius')->subDays(6)->startOfDay()->toDateString(),
            'week_end_date' => now('Europe/Vilnius')->endOfDay()->toDateString(),
            'user_id' => $kid->id,
            'family_id' => $family->id,
            'completed_goals_count' => 6,
            'rank' => 5,
            'participants_count' => 70,
            'generated_at' => now(),
        ]);

        $this->actingAs($parent)
            ->getJson('/family/summary')
            ->assertOk()
            ->assertJsonPath('kids.0.id', $kid->id)
            ->assertJsonPath('kids.0.global_weekly_rank.rank', 5)
            ->assertJsonPath('kids.0.global_weekly_rank.completed_goals_count', 6);
    }

    public function test_dashboard_summary_invalidates_when_a_goal_changes_and_can_be_bypassed(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 300]);

        $family = Family::query()->create(['name' => 'Cache Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'First goal',
            'target_lemo' => 10,
            'status' => 'active',
            'created_by' => $parent->id,
        ]);

        $first = $this->actingAs($parent)->getJson('/dashboard/summary');
        $first->assertOk()->assertJsonPath('goals.open', 1);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Second goal',
            'target_lemo' => 10,
            'status' => 'active',
            'created_by' => $parent->id,
        ]);

        $cached = $this->actingAs($parent)->getJson('/dashboard/summary');
        $cached->assertOk()->assertJsonPath('goals.open', 2);

        Goal::query()->where('title', 'Second goal')->update(['status' => 'archived']);
        $this->getJson('/dashboard/summary')->assertJsonPath('goals.open', 2);

        $fresh = $this->actingAs($parent)->getJson('/dashboard/summary?fresh=1');
        $fresh->assertOk()->assertJsonPath('goals.open', 1);

        $refreshedCache = $this->actingAs($parent)->getJson('/dashboard/summary');
        $refreshedCache->assertOk()->assertJsonPath('goals.open', 1);
    }

    public function test_a_change_during_a_forced_refresh_is_not_cached_as_the_new_version(): void
    {
        config(['performance.dashboard_summary_cache_seconds' => 300]);
        $family = Family::create(['name' => 'Concurrent family']);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id, 'onboarding_completed_at' => now()]);
        $kid = User::factory()->create(['role' => 'kid', 'family_id' => $family->id]);
        $attributes = ['family_id' => $family->id, 'child_id' => $kid->id, 'created_by' => $parent->id,
            'title' => 'First goal', 'target_lemo' => 5, 'status' => 'active'];
        Goal::create($attributes);
        $armed = true;
        \Illuminate\Support\Facades\DB::listen(function ($query) use (&$armed, $attributes): void {
            if ($armed && str_contains($query->sql, 'MAX(updated_at) AS latest_update_at') && str_contains($query->sql, 'goals')) {
                $armed = false;
                Goal::create(array_merge($attributes, ['title' => 'Concurrent goal']));
            }
        });

        $this->actingAs($parent)->getJson('/dashboard/summary?fresh=1')->assertOk()->assertJsonPath('goals.open', 1);
        $this->getJson('/dashboard/summary')->assertOk()->assertJsonPath('goals.open', 2);
    }

    public function test_parent_premium_upsell_requires_two_weeks_of_active_use(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);
        $this->travelTo(now()->startOfDay());

        $family = Family::query()->create(['name' => 'Active Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
            'onboarding_completed_at' => now()->subDays(20),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        foreach ([20, 12, 8, 4, 1] as $daysAgo) {
            Goal::query()->create([
                'family_id' => $family->id,
                'child_id' => $kid->id,
                'title' => "Completed {$daysAgo} days ago",
                'target_lemo' => 1,
                'status' => Goal::STATUS_COMPLETED,
                'created_by' => $parent->id,
                'completed_at' => now()->subDays($daysAgo),
            ]);
        }

        $this->actingAs($parent)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('premium_upsell.eligible', true)
            ->assertJsonPath('premium_upsell.active_days_last_14', 4)
            ->assertJsonPath('premium_upsell.completed_goals_total', 5);
    }

    public function test_parent_premium_upsell_stays_hidden_during_first_two_weeks(): void
    {
        Cache::flush();
        config(['performance.dashboard_summary_cache_seconds' => 0]);
        $this->travelTo(now()->startOfDay());

        $family = Family::query()->create(['name' => 'New Active Family']);
        $parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $family->id,
            'timezone' => 'Europe/Vilnius',
            'onboarding_completed_at' => now()->subDays(10),
        ]);
        $kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        foreach ([10, 8, 6, 4, 1] as $daysAgo) {
            Goal::query()->create([
                'family_id' => $family->id,
                'child_id' => $kid->id,
                'title' => "Recent completion {$daysAgo}",
                'target_lemo' => 1,
                'status' => Goal::STATUS_COMPLETED,
                'created_by' => $parent->id,
                'completed_at' => now()->subDays($daysAgo),
            ]);
        }

        $this->actingAs($parent)
            ->getJson('/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('premium_upsell.eligible', false)
            ->assertJsonPath('premium_upsell.active_days_last_14', 5)
            ->assertJsonPath('premium_upsell.completed_goals_total', 5);
    }
}
