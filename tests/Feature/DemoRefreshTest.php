<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\Goal;
use App\Models\User;
use App\Support\DemoFamily;
use Database\Seeders\DemoFamilySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The demo is the main trial surface, so it has to look like a family that is
 * winning. Two things used to break that: deadlines are seeded relative to
 * now() and rot without a refresh, and the cheapest reward was extra screen
 * time, which the service picks as the default saving goal.
 */
class DemoRefreshTest extends TestCase
{
    use RefreshDatabase;

    private function demoFamilyIds(): \Illuminate\Support\Collection
    {
        return User::query()
            ->whereIn('email', DemoFamily::allEmails())
            ->pluck('family_id')
            ->filter()
            ->unique();
    }

    public function test_refreshing_puts_every_demo_deadline_back_in_the_future(): void
    {
        $this->seed(DemoFamilySeeder::class);

        // Age the demo the way real time does: everything seeded "in 3 days" is
        // overdue a few weeks later, and the kid screen then greets a visitor
        // with nothing but red.
        Goal::query()->whereIn('family_id', $this->demoFamilyIds())
            ->whereNotNull('deadline_at')
            ->update(['deadline_at' => now()->subDays(20)]);

        $this->assertTrue(
            Goal::query()->whereIn('family_id', $this->demoFamilyIds())
                ->whereNotNull('deadline_at')
                ->where('deadline_at', '<', now())
                ->exists(),
            'the test needs an aged demo to be meaningful'
        );

        $this->artisan('demo:refresh')->assertSuccessful();

        $overdue = Goal::query()->whereIn('family_id', $this->demoFamilyIds())
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<', now())
            ->count();

        $this->assertSame(0, $overdue, 'a refreshed demo must not show overdue goals');
    }

    public function test_the_cheapest_demo_reward_is_not_more_screen_time(): void
    {
        $this->seed(DemoFamilySeeder::class);

        foreach ($this->demoFamilyIds() as $familyId) {
            // RewardProgressService falls back to the cheapest award when no
            // saving goal is set, so the cheapest one is what most visitors see.
            $cheapest = Award::query()->where('family_id', $familyId)
                ->orderBy('price_lemo')->orderBy('id')->first();

            $this->assertNotNull($cheapest);
            $this->assertStringNotContainsStringIgnoringCase('screen', $cheapest->title);
            $this->assertStringNotContainsStringIgnoringCase('ekrano', $cheapest->title);
            $this->assertStringNotContainsStringIgnoringCase('bildschirm', $cheapest->title);
        }
    }

    public function test_the_demo_child_has_already_won_something_today(): void
    {
        $this->seed(DemoFamilySeeder::class);

        foreach ($this->demoFamilyIds() as $familyId) {
            $open = Goal::query()->where('family_id', $familyId)
                ->where('status', Goal::STATUS_ACTIVE)->count();
            $doneToday = Goal::query()->where('family_id', $familyId)
                ->where('status', Goal::STATUS_COMPLETED)
                ->where('completed_at', '>=', now()->startOfDay())->count();

            // The dashboard divides today's completions by everything tracked
            // today, so a demo with nothing done greets visitors with 0%.
            $this->assertGreaterThan(0, $doneToday, "family {$familyId} shows no win today");
            $this->assertSame(
                50,
                (int) round(100 * $doneToday / max(1, $open + $doneToday)),
                "family {$familyId} should sit at 50 percent for the day"
            );
        }
    }

    public function test_dry_run_reports_without_touching_the_demo(): void
    {
        $this->seed(DemoFamilySeeder::class);

        $before = Goal::query()->whereIn('family_id', $this->demoFamilyIds())
            ->orderBy('id')->pluck('deadline_at', 'id');

        $this->artisan('demo:refresh --dry-run')->assertSuccessful();

        $after = Goal::query()->whereIn('family_id', $this->demoFamilyIds())
            ->orderBy('id')->pluck('deadline_at', 'id');

        $this->assertEquals($before, $after);
    }
}
