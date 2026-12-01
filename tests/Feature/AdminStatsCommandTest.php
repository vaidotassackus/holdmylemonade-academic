<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\Goal;
use App\Models\PremiumSubscription;
use App\Models\User;
use App\Notifications\AdminStatisticsReportNotification;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminStatsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_admin_stats_schedule_runs_at_midnight_in_admin_timezone(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'admin-stats:send daily'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertSame(config('services.admin_notifications.timezone'), $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }

    public function test_weekly_admin_stats_schedule_runs_at_monday_midnight_in_admin_timezone(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'admin-stats:send weekly'));

        $this->assertNotNull($event);
        $this->assertSame('0 0 * * 1', $event->expression);
        $this->assertSame(config('services.admin_notifications.timezone'), $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }

    public function test_daily_admin_stats_uses_previous_admin_day_boundaries(): void
    {
        Notification::fake();

        config([
            'services.admin_notifications.email' => 'admin@example.com',
            'services.admin_notifications.timezone' => 'Europe/Vilnius',
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-04-21 21:05:00', 'UTC'));

        try {
            \App\Models\User::factory()->create([
                'role' => 'parent',
                'created_at' => CarbonImmutable::parse('2026-04-20 20:59:59', 'UTC'),
            ]);

            \App\Models\User::factory()->create([
                'role' => 'parent',
                'created_at' => CarbonImmutable::parse('2026-04-20 21:00:00', 'UTC'),
            ]);

            \App\Models\User::factory()->create([
                'role' => 'kid',
                'created_at' => CarbonImmutable::parse('2026-04-21 20:59:59', 'UTC'),
            ]);

            \App\Models\User::factory()->create([
                'role' => 'kid',
                'created_at' => CarbonImmutable::parse('2026-04-21 21:00:00', 'UTC'),
            ]);

            $this->artisan('admin-stats:send daily')
                ->assertSuccessful();

            Notification::assertSentOnDemand(
                AdminStatisticsReportNotification::class,
                function (AdminStatisticsReportNotification $notification, array $channels, $notifiable): bool {
                    $mail = $notification->toMail($notifiable);
                    $rows = $mail->viewData['sections'][0]['rows'] ?? [];

                    return $notifiable->routeNotificationFor('mail') === 'admin@example.com'
                        && $mail->viewData['periodLabel'] === '2026-04-21 - 2026-04-21'
                        && $mail->viewData['comparisonPeriodLabel'] === '2026-04-20 - 2026-04-20'
                        && ($rows[0]['period'] ?? null) === 2
                        && ($rows[0]['comparison'] ?? null) === 1
                        && ($rows[1]['period'] ?? null) === 1
                        && ($rows[1]['comparison'] ?? null) === 1
                        && ($rows[2]['period'] ?? null) === 1
                        && ($rows[2]['comparison'] ?? null) === 0
                        && $channels === ['mail'];
                }
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_daily_admin_stats_adds_active_families_and_kids_with_comparison_trends(): void
    {
        Notification::fake();

        config([
            'services.admin_notifications.email' => 'admin@example.com',
            'services.admin_notifications.timezone' => 'Europe/Vilnius',
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-04-21 21:05:00', 'UTC'));

        try {
            [$familyA, $kidsA] = $this->createFamilyWithKids(2, 'Daily A');
            [$familyB, $kidsB] = $this->createFamilyWithKids(1, 'Daily B');

            $this->createCompletedGoal($familyA, $kidsA[0], '2026-04-20 08:00:00');
            $this->createCompletedGoal($familyA, $kidsA[0], '2026-04-20 09:00:00');

            $this->createCompletedGoal($familyA, $kidsA[0], '2026-04-21 08:00:00');
            $this->createCompletedGoal($familyA, $kidsA[1], '2026-04-21 09:00:00');
            $this->createCompletedGoal($familyB, $kidsB[0], '2026-04-21 10:00:00');

            $this->artisan('admin-stats:send daily')->assertSuccessful();

            Notification::assertSentOnDemand(
                AdminStatisticsReportNotification::class,
                function (AdminStatisticsReportNotification $notification): bool {
                    $mail = $notification->toMail(null);
                    $rows = collect($mail->viewData['sections'])
                        ->flatMap(fn (array $section) => $section['rows'])
                        ->keyBy('label');

                    $this->assertSame(3, $rows['Completed goals']['period']);
                    $this->assertSame(2, $rows['Completed goals']['comparison']);
                    $this->assertSame('increase', $rows['Completed goals']['trend']);
                    $this->assertSame(3, $rows['Active kids']['period']);
                    $this->assertSame(1, $rows['Active kids']['comparison']);
                    $this->assertSame('increase', $rows['Active kids']['trend']);
                    $this->assertSame(2, $rows['Active families']['period']);
                    $this->assertSame(1, $rows['Active families']['comparison']);
                    $this->assertSame('increase', $rows['Active families']['trend']);

                    $html = view('emails.admin.statistics-report', $mail->viewData)->render();
                    $this->assertStringContainsString('(Previous day: 2)', $html);
                    $this->assertStringContainsString('color:#16a34a;font-weight:700;', $html);

                    return true;
                }
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_weekly_admin_stats_compares_with_previous_week_and_marks_a_drop_red(): void
    {
        Notification::fake();

        config([
            'services.admin_notifications.email' => 'admin@example.com',
            'services.admin_notifications.timezone' => 'Europe/Vilnius',
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-04-26 21:05:00', 'UTC'));

        try {
            [$family, $kids] = $this->createFamilyWithKids(1, 'Weekly');

            $this->createCompletedGoal($family, $kids[0], '2026-04-13 09:00:00');
            $this->createCompletedGoal($family, $kids[0], '2026-04-19 09:00:00');
            $this->createCompletedGoal($family, $kids[0], '2026-04-20 09:00:00');

            $this->artisan('admin-stats:send weekly')->assertSuccessful();

            Notification::assertSentOnDemand(
                AdminStatisticsReportNotification::class,
                function (AdminStatisticsReportNotification $notification): bool {
                    $mail = $notification->toMail(null);
                    $rows = collect($mail->viewData['sections'])
                        ->flatMap(fn (array $section) => $section['rows'])
                        ->keyBy('label');

                    $this->assertSame('2026-04-20 - 2026-04-26', $mail->viewData['periodLabel']);
                    $this->assertSame('2026-04-13 - 2026-04-19', $mail->viewData['comparisonPeriodLabel']);
                    $this->assertSame(1, $rows['Completed goals']['period']);
                    $this->assertSame(2, $rows['Completed goals']['comparison']);
                    $this->assertSame('decrease', $rows['Completed goals']['trend']);

                    $html = view('emails.admin.statistics-report', $mail->viewData)->render();
                    $this->assertStringContainsString('(Previous week: 2)', $html);
                    $this->assertStringContainsString('color:#dc2626;font-weight:700;', $html);

                    return true;
                }
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_admin_stats_leave_the_demo_families_out_of_every_count(): void
    {
        Notification::fake();

        config([
            'services.admin_notifications.email' => 'admin@example.com',
            'services.admin_notifications.timezone' => 'Europe/Vilnius',
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-04-21 21:05:00', 'UTC'));

        try {
            $inPeriod = CarbonImmutable::parse('2026-04-21 08:00:00', 'UTC');

            // The demo is re-seeded every night, so all of its rows are always
            // "new": exactly the noise the report has to leave out.
            foreach ([false, true] as $isDemo) {
                $family = Family::forceCreate([
                    'name' => $isDemo ? 'Demo Family' : 'Real family',
                    'is_demo' => $isDemo,
                    'created_at' => $inPeriod,
                    'updated_at' => $inPeriod,
                ]);
                $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id, 'created_at' => $inPeriod]);
                $kid = User::factory()->create(['role' => 'kid', 'family_id' => $family->id, 'created_at' => $inPeriod]);

                $goal = Goal::query()->create([
                    'family_id' => $family->id,
                    'child_id' => $kid->id,
                    'title' => 'Completed goal',
                    'target_lemo' => 1,
                    'progress_lemo' => 1,
                    'status' => Goal::STATUS_COMPLETED,
                    'created_by' => $parent->id,
                    'completed_at' => $inPeriod,
                ]);
                $goal->forceFill(['created_at' => $inPeriod, 'approved_at' => $inPeriod])->save();

                $award = Award::forceCreate([
                    'family_id' => $family->id,
                    'title' => 'Ice cream',
                    'price_lemo' => 1,
                    'created_by' => $parent->id,
                    'created_at' => $inPeriod,
                    'updated_at' => $inPeriod,
                ]);
                AwardRedemption::forceCreate([
                    'award_id' => $award->id,
                    'child_id' => $kid->id,
                    'family_id' => $family->id,
                    'status' => 'pending',
                    'created_at' => $inPeriod,
                    'updated_at' => $inPeriod,
                ]);
                PremiumSubscription::forceCreate([
                    'family_id' => $family->id,
                    'provider' => $isDemo ? 'demo' : 'stripe',
                    'status' => 'active',
                    'created_at' => $inPeriod,
                    'updated_at' => $inPeriod,
                ]);
            }

            // A parent who has not created a family yet is still a real user.
            User::factory()->create(['role' => 'parent', 'family_id' => null, 'created_at' => $inPeriod]);

            $this->artisan('admin-stats:send daily')->assertSuccessful();

            Notification::assertSentOnDemand(
                AdminStatisticsReportNotification::class,
                function (AdminStatisticsReportNotification $notification): bool {
                    $rows = collect($notification->toMail(null)->viewData['sections'])
                        ->flatMap(fn (array $section) => $section['rows'])
                        ->keyBy('label');

                    $expected = [
                        'New users' => [3, 3],
                        'New parents' => [2, 2],
                        'New kids' => [1, 1],
                        'Active kids' => [1, null],
                        'New families' => [1, 1],
                        'Active families' => [1, null],
                        'New goals' => [1, 1],
                        'Approved goals' => [1, 1],
                        'Completed goals' => [1, 1],
                        'Award redemptions' => [1, 1],
                        'New awards' => [1, 1],
                        'New premium subscriptions' => [1, 1],
                        'Active premium families now' => [1, null],
                    ];

                    foreach ($expected as $label => [$period, $total]) {
                        $this->assertSame($period, $rows[$label]['period'], $label);
                        if ($total !== null) {
                            $this->assertSame($total, $rows[$label]['total'], $label.' (total)');
                        }
                    }

                    return true;
                }
            );
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    private function createFamilyWithKids(int $count, string $name): array
    {
        $family = Family::query()->create(['name' => $name]);
        $kids = User::factory()->count($count)->create([
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        return [$family, $kids];
    }

    private function createCompletedGoal(Family $family, User $kid, string $completedAtUtc): void
    {
        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $kid->id,
            'title' => 'Completed goal',
            'target_lemo' => 1,
            'progress_lemo' => 1,
            'status' => Goal::STATUS_COMPLETED,
            'created_by' => $kid->id,
            'completed_at' => CarbonImmutable::parse($completedAtUtc, 'UTC'),
        ]);
    }
}
