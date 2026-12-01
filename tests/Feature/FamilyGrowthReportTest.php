<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\Family;
use App\Models\Goal;
use App\Models\PremiumSubscription;
use App\Models\User;
use App\Services\FamilyGrowthRecorder;
use App\Services\FamilyGrowthReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FamilyGrowthReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-09-06 12:00:00', 'UTC'));
        config([
            'services.admin_notifications.email' => 'owner@example.test',
            'growth.owner_family_ids' => [],
            'growth.test_family_ids' => [],
            'growth.timezone' => 'Europe/Vilnius',
        ]);
    }

    public function test_legacy_report_redirects_to_existing_admin_without_main_app_authentication(): void
    {
        $this->get('/admin/growth')->assertStatus(302)->assertRedirect('https://admin.holdmylemonade.com/growth');
        $family = $this->family('2026-08-01');
        $parent = $this->user($family);
        $this->actingAs($parent)->get('/admin/growth')->assertRedirect('https://admin.holdmylemonade.com/growth');

        $unverified = $this->user($family, ['email' => 'owner@example.test', 'email_verified_at' => null]);
        $this->actingAs($unverified)->get('/admin/growth')->assertRedirect('https://admin.holdmylemonade.com/growth');

        $kid = $this->user($family, ['role' => 'kid', 'is_admin' => true]);
        $this->actingAs($kid)->get('/admin/growth')->assertRedirect('https://admin.holdmylemonade.com/growth');
        $parent->forceFill(['is_admin' => true])->saveQuietly();
        $this->actingAs($parent)->get('/admin/growth')->assertRedirect('https://admin.holdmylemonade.com/growth');
    }

    public function test_legacy_report_preserves_only_valid_report_filters_on_a_fixed_admin_host(): void
    {
        $query = http_build_query([
            'segment' => 'external', 'as_of' => '2026-09-06', 'format' => 'json',
            'redirect' => 'https://example.test/steal', 'url' => '//example.test',
            'token' => 'private-token', 'family_id' => '2', 'utm_campaign' => 'private-campaign',
        ]);
        $response = $this->getJson('/admin/growth?'.$query);
        $response->assertStatus(302)
            ->assertRedirect('https://admin.holdmylemonade.com/growth?as_of=2026-09-06&segment=external&format=json')
            ->assertDontSee('private-token')->assertDontSee('private-campaign')->assertDontSee('example.test');
        $this->get('/admin/growth?as_of=&segment=&format=')->assertRedirect('https://admin.holdmylemonade.com/growth');
        foreach (['real', 'external', 'owner', 'demo', 'test', 'all'] as $segment) {
            $this->get('/admin/growth?segment='.$segment)->assertRedirect('https://admin.holdmylemonade.com/growth?segment='.$segment);
        }
    }

    public function test_legacy_redirect_and_report_data_remain_private_without_personal_data_or_trackers(): void
    {
        $family = $this->family('2026-08-01');
        $owner = $this->user($family, ['email' => 'Owner@example.test', 'name' => 'Private Admin Name']);
        $external = $this->family('2026-08-02');
        $this->user($external, ['name' => 'Private Child Name', 'role' => 'kid']);
        config(['growth.owner_family_ids' => [$family->id]]);
        $response = $this->actingAs($owner)->get('/admin/growth');
        $response->assertRedirect('https://admin.holdmylemonade.com/growth')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee('Private Admin Name')->assertDontSee('Private Child Name')
            ->assertDontSee('googletagmanager')->assertDontSee('fbq(')->assertDontSee('views');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));

        $jsonRedirect = $this->getJson('/admin/growth?format=json&as_of=2026-09-06');
        $jsonRedirect->assertRedirect('https://admin.holdmylemonade.com/growth?as_of=2026-09-06&format=json')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('views');
        $this->assertStringContainsString('no-store', $jsonRedirect->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $jsonRedirect->headers->get('Cache-Control'));

        $report = $this->report();
        $this->assertSame(2, $report['views']['real']['summary']['families']);
        $this->assertSame(1, $report['views']['external']['summary']['families']);
        $this->assertSame(1, $report['views']['owner']['summary']['families']);
        $this->assertSame('2026-09-05T21:00:00+00:00', $report['as_of_exclusive']);
        foreach (['Private Admin Name', 'Private Child Name', 'Owner@example.test', 'family_id'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, json_encode($report));
        }
    }

    public function test_legacy_report_rejects_invalid_filters_before_redirecting(): void
    {
        $this->getJson('/admin/growth?as_of=2026-02-30')->assertUnprocessable();
        $this->getJson('/admin/growth?as_of=2026-09-07')->assertUnprocessable();
        $this->getJson('/admin/growth?as_of=2019-12-31')->assertUnprocessable();
        $this->getJson('/admin/growth?segment=everyone')->assertUnprocessable();
        $this->getJson('/admin/growth?format=html')->assertUnprocessable();
        $this->getJson('/admin/growth?segment[]=real')->assertUnprocessable();
        $this->getJson('/admin/growth?as_of[]=2026-09-06')->assertUnprocessable();
        $this->getJson('/admin/growth?format[]=json')->assertUnprocessable();
    }

    public function test_owner_demo_and_explicit_test_families_are_excluded_without_guessing_names(): void
    {
        $owner = $this->family('2026-08-01');
        $this->user($owner, ['email' => 'OWNER@example.test']);
        $otherOwner = $this->family('2026-08-01');
        $test = $this->family('2026-08-01');
        $this->demoFamily('2026-08-01');
        $this->demoFamily('2026-08-01');
        // A demo looking address or a demo grant alone does not make a family
        // a demo: families.is_demo is the only mark.
        $external = $this->family('2026-08-01');
        $this->user($external, ['name' => 'Vakaris', 'email' => 'demo-parent@holdmylemonade.com']);
        PremiumSubscription::create(['family_id' => $external->id, 'provider' => 'demo', 'status' => 'active']);
        config(['growth.owner_family_ids' => [$owner->id, $otherOwner->id], 'growth.test_family_ids' => [$test->id]]);

        $views = $this->report()['views'];
        $this->assertSame(3, $views['real']['summary']['families']);
        $this->assertSame(1, $views['external']['summary']['families']);
        $this->assertSame(2, $views['owner']['summary']['families']);
        $this->assertSame(2, $views['demo']['summary']['families']);
        $this->assertSame(1, $views['test']['summary']['families']);
        $this->assertSame(6, $views['all']['summary']['families']);
    }

    public function test_real_families_are_the_first_report_view_with_external_as_a_separate_view(): void
    {
        $owner = $this->family('2026-07-01');
        $this->user($owner, ['email' => 'owner@example.test']);
        $this->family('2026-08-01');
        $this->demoFamily('2026-08-01');
        config(['growth.owner_family_ids' => [$owner->id]]);

        $views = $this->report()['views'];
        $this->assertSame('real', array_key_first($views));
        $this->assertSame(2, $views['real']['summary']['families']);
        $this->assertSame(1, $views['external']['summary']['families']);
        $this->assertSame(3, $views['all']['summary']['families']);
    }

    public function test_real_view_aggregates_owner_and_external_activity_cohorts_attribution_and_premium(): void
    {
        $owner = $this->family('2026-07-01 00:00:00');
        $external = $this->family('2026-08-01 00:00:00');
        $recent = $this->family('2026-09-05 00:00:00');
        $test = $this->family('2026-07-01 00:00:00');
        $demo = $this->demoFamily('2026-07-01 00:00:00');
        config(['growth.owner_family_ids' => [$owner->id], 'growth.test_family_ids' => [$test->id]]);

        foreach ([$owner, $test, $demo] as $family) {
            foreach (['2026-07-02', '2026-07-08', '2026-07-22', '2026-09-01', '2026-09-02'] as $index => $date) {
                $this->completion($family, $date, $index + 1);
            }
        }
        $this->completion($external, '2026-09-02');
        $this->completion($recent, '2026-09-05 01:00:00');
        foreach ([[$owner, 'home', 'web'], [$external, 'article_routine', 'android'], [$recent, 'home', 'web']] as [$family, $entry, $platform]) {
            DB::table('family_growth_events')->insert(array_merge(
                app(FamilyGrowthRecorder::class)->attributes($family->id, 'family_registered', 'family', $family->id, $family->created_at),
                ['entry_point' => $entry, 'platform' => $platform],
            ));
        }
        foreach ([$owner, $external, $test, $demo] as $family) {
            PremiumSubscription::create([
                'family_id' => $family->id, 'provider' => 'stripe', 'provider_subscription_id' => 'sub_growth_'.$family->id,
                'status' => 'active', 'ends_at' => now()->addMonth(),
            ]);
            DB::table('verified_payments')->insert([
                'family_id' => $family->id, 'provider' => 'stripe', 'transaction_id' => 'in_growth_'.$family->id,
                'subscription_id' => 'sub_growth_'.$family->id, 'analytics_id' => hash('sha256', 'growth_'.$family->id),
                'amount' => 4, 'currency' => 'EUR', 'kind' => 'invoice', 'paid_at' => '2026-09-01 00:00:00',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $views = $this->report()['views'];
        $real = $views['real'];
        $this->assertSame(3, $real['summary']['families']);
        $this->assertSame(7, $real['summary']['completions']);
        $this->assertSame(3, $real['summary']['active7']);
        $this->assertSame(1, $real['summary']['weekly_active_2_days']);
        foreach (['first72', 'w2', 'w4'] as $metric) {
            $this->assertSame(['eligible' => 2, 'active' => 1, 'rate' => 50.0], $real['summary'][$metric]);
        }
        $this->assertSame(['2026-07', '2026-08', '2026-09'], array_keys($real['cohorts']));
        $this->assertSame(1, $real['cohorts']['2026-07']['families']);
        $this->assertSame(1, $real['cohorts']['2026-08']['families']);
        $this->assertSame(0, $real['cohorts']['2026-09']['first72']['eligible']);
        $this->assertSame(2, $real['entry_points']['home']['families']);
        $this->assertSame(1, $real['entry_points']['article_routine']['families']);
        $this->assertSame(2, $real['platforms']['web']['families']);
        $this->assertSame(1, $real['platforms']['android']['families']);
        $this->assertSame(2, $real['premium_now']['confirmed_paid']);
        $this->assertSame(1, $views['external']['premium_now']['confirmed_paid']);
        $this->assertSame(1, $views['owner']['premium_now']['confirmed_paid']);
        $this->assertSame(4, $views['all']['premium_now']['confirmed_paid']);
        $this->assertSame(17, $views['all']['summary']['completions']);
    }

    public function test_admin_permissions_and_notification_email_changes_do_not_change_family_segmentation(): void
    {
        $owner = $this->family('2026-07-01');
        $firstAdmin = $this->user($this->family('2026-08-01'), ['email' => 'first-admin@example.test']);
        $secondAdmin = $this->user($this->family('2026-08-02'), ['email' => 'second-admin@example.test']);
        config(['growth.owner_family_ids' => [$owner->id]]);
        $before = $this->report()['views'];

        $firstAdmin->forceFill(['is_admin' => true])->saveQuietly();
        $this->assertSame($before, $this->report()['views']);
        $firstAdmin->forceFill(['is_admin' => false])->saveQuietly();
        $secondAdmin->forceFill(['is_admin' => true])->saveQuietly();
        $this->assertSame($before, $this->report()['views']);
        config(['services.admin_notifications.email' => $firstAdmin->email]);
        $this->assertSame($before, $this->report()['views']);
        config(['services.admin_notifications.email' => $secondAdmin->email]);
        $this->assertSame($before, $this->report()['views']);
        $this->assertSame(1, $before['owner']['summary']['families']);
        $this->assertSame(2, $before['external']['summary']['families']);
        $this->assertSame(3, $before['real']['summary']['families']);
    }

    public function test_demo_and_test_classifications_take_priority_over_explicit_owner_membership(): void
    {
        $owner = $this->family('2026-07-01');
        $external = $this->family('2026-08-01');
        $test = $this->family('2026-08-01');
        $demo = $this->demoFamily('2026-08-01');
        PremiumSubscription::create(['family_id' => $demo->id, 'provider' => 'demo', 'status' => 'active']);
        config([
            'growth.owner_family_ids' => [$owner->id, $test->id, $demo->id],
            'growth.test_family_ids' => [$test->id, $demo->id],
        ]);

        $views = $this->report()['views'];
        $this->assertSame(2, $views['real']['summary']['families']);
        foreach (['owner', 'external', 'test', 'demo'] as $segment) {
            $this->assertSame(1, $views[$segment]['summary']['families']);
        }
        $this->assertSame(4, $views['all']['summary']['families']);
        $this->assertSame(0, $views['real']['premium_now']['demo']);
        $this->assertSame(1, $views['demo']['premium_now']['demo']);
    }

    public function test_activation_and_retention_only_include_fully_mature_cohorts(): void
    {
        $cutoff = CarbonImmutable::parse('2026-09-06 00:00:00', 'UTC');
        $old = $this->family($cutoff->subDays(40));
        $boundary = $this->family($cutoff->subDays(14));
        $young = $this->family($cutoff->subDays(10));
        $new = $this->family($cutoff->subDays(2));
        $almostFourWeeks = $this->family($cutoff->subDays(28)->addSecond());
        foreach ([1, 7, 21] as $days) {
            $this->completion($old, CarbonImmutable::parse($old->created_at)->addDays($days), $days);
        }
        $this->completion($boundary, CarbonImmutable::parse($boundary->created_at)->addHours(72));
        $this->completion($boundary, $cutoff, 2); // Exclusive cutoff and exclusive W2 upper boundary.
        $this->completion($young, CarbonImmutable::parse($young->created_at)->addDay());
        $this->completion($young, CarbonImmutable::parse($young->created_at)->addDays(8), 2);
        $this->completion($new, CarbonImmutable::parse($new->created_at)->addHour());
        $this->completion($almostFourWeeks, CarbonImmutable::parse($almostFourWeeks->created_at)->addDays(21));

        $summary = $this->report($cutoff)['views']['external']['summary'];
        $this->assertSame(5, $summary['families']);
        $this->assertSame(['eligible' => 4, 'active' => 2, 'rate' => 50.0], $summary['first72']);
        $this->assertSame(['eligible' => 3, 'active' => 1, 'rate' => 33.3], $summary['w2']);
        $this->assertSame(['eligible' => 1, 'active' => 1, 'rate' => 100.0], $summary['w4']);
        $this->assertSame(8, $summary['completions']);
    }

    public function test_retention_upper_boundaries_do_not_count_and_empty_denominators_are_unknown(): void
    {
        $family = $this->family('2026-07-01 00:00:00');
        foreach ([3, 14, 28] as $days) {
            $this->completion($family, CarbonImmutable::parse($family->created_at)->addDays($days), $days);
        }
        $views = $this->report()['views'];
        foreach (['first72', 'w2', 'w4'] as $metric) {
            $this->assertSame(['eligible' => 1, 'active' => 0, 'rate' => 0.0], $views['external']['summary'][$metric]);
            $this->assertSame(['eligible' => 0, 'active' => 0, 'rate' => null], $views['owner']['summary'][$metric]);
        }
    }

    public function test_weekly_activity_counts_distinct_local_days_and_excludes_cutoff_and_old_events(): void
    {
        $cutoff = CarbonImmutable::parse('2026-09-06 00:00:00', 'Europe/Vilnius');
        $twoDays = $this->family('2026-07-01');
        $this->completion($twoDays, '2026-09-01 20:59:59', 1);
        $this->completion($twoDays, '2026-09-01 21:00:00', 2); // Same UTC date, separate Vilnius dates.
        $oneDay = $this->family('2026-07-01');
        $this->completion($oneDay, '2026-09-02 10:00:00', 1);
        $this->completion($oneDay, '2026-09-02 11:00:00', 2);
        $boundary = $this->family('2026-07-01');
        $this->completion($boundary, '2026-08-29 20:59:59', 1);
        $this->completion($boundary, '2026-08-29 21:00:00', 2);
        $this->completion($boundary, $cutoff, 3);
        $this->family($cutoff); // A registration exactly at the cutoff is excluded too.

        $s = $this->report($cutoff)['views']['external']['summary'];
        $this->assertSame(3, $s['families']);
        $this->assertSame(3, $s['active7']);
        $this->assertSame(1, $s['weekly_active_2_days']);
        $this->assertSame(6, $s['completions']);
    }

    public function test_observer_preserves_completion_evidence_after_reopen_and_goal_deletion(): void
    {
        $family = Family::create(['name' => 'Private Family']);
        $kid = User::factory()->create(['role' => 'kid', 'family_id' => $family->id]);
        $goal = Goal::create(['family_id' => $family->id, 'child_id' => $kid->id, 'created_by' => $kid->id, 'title' => 'Private Goal', 'status' => 'active']);
        $goal->update(['status' => 'completed', 'completed_at' => now()]);
        $this->travel(1)->minutes();
        $goal->update(['status' => 'active', 'completed_at' => null]);
        $goal->delete();

        foreach (['family_registered', 'child_created', 'goal_created', 'goal_completed', 'goal_reopened', 'goal_deleted'] as $event) {
            $this->assertDatabaseHas('family_growth_events', ['family_id' => $family->id, 'event' => $event, 'provenance' => 'live']);
        }
        $s = $this->report(CarbonImmutable::now()->addSecond())['views']['external']['summary'];
        $this->assertSame(1, $s['goal_completed']);
        $this->assertSame(1, $s['completions']);
        $this->assertStringNotContainsString('Private Goal', DB::table('family_growth_events')->get()->toJson());
    }

    public function test_query_builder_signup_family_is_recorded_when_user_is_attached(): void
    {
        $familyId = DB::table('families')->insertGetId(['name' => 'Raw signup', 'created_at' => now(), 'updated_at' => now()]);
        $parent = User::factory()->create(['role' => 'parent']);
        $parent->update(['family_id' => $familyId]);
        $parent->update(['name' => 'Changed name']);
        $this->assertSame(1, DB::table('family_growth_events')->where('event', 'family_registered')->where('family_id', $familyId)->count());
    }

    public function test_live_reward_approval_and_delivery_are_recorded_separately(): void
    {
        $family = $this->family('2026-08-01');
        $kid = $this->user($family, ['role' => 'kid']);
        $award = Award::create(['family_id' => $family->id, 'created_by' => $kid->id, 'title' => 'Private reward', 'price_lemo' => 2]);
        $redemption = AwardRedemption::create(['family_id' => $family->id, 'child_id' => $kid->id, 'award_id' => $award->id, 'status' => 'pending']);
        $this->travel(1)->minutes();
        $redemption->update(['status' => 'approved']);
        $s = $this->report(CarbonImmutable::now()->addSecond())['views']['external']['summary'];
        $this->assertSame(1, $s['reward_requested']);
        $this->assertSame(1, $s['reward_approved']);
    }

    public function test_backfill_is_idempotent_preserves_live_evidence_and_does_not_modify_product_records(): void
    {
        $family = $this->family('2026-08-01');
        $kid = $this->user($family, ['role' => 'kid', 'created_at' => '2026-08-01 01:00:00']);
        $goal = Goal::withoutEvents(fn () => Goal::forceCreate([
            'family_id' => $family->id, 'child_id' => $kid->id, 'created_by' => $kid->id, 'title' => 'Surviving historical goal',
            'status' => 'completed', 'completed_at' => '2026-08-02 10:00:00',
            'created_at' => '2026-08-01 02:00:00', 'updated_at' => '2026-08-02 10:00:00',
        ]));
        $this->completion($family, '2026-08-02 10:00:00', $goal->id);
        $before = $goal->fresh()->getRawOriginal();
        $this->artisan('growth:backfill')->assertSuccessful();
        $firstCount = DB::table('family_growth_events')->count();
        $this->artisan('growth:backfill')->expectsOutputToContain('Imported 0 historical evidence rows.')->assertSuccessful();
        $this->assertSame($firstCount, DB::table('family_growth_events')->count());
        $this->assertSame(4, $firstCount);
        $this->assertSame($before, $goal->fresh()->getRawOriginal());
        $this->assertDatabaseHas('family_growth_events', ['family_id' => $family->id, 'event' => 'goal_completed', 'provenance' => 'live']);
        $this->assertDatabaseHas('family_growth_events', ['family_id' => $family->id, 'event' => 'family_registered', 'provenance' => 'historical', 'platform' => 'unknown']);
        $report = $this->report();
        $this->assertSame(3, $report['evidence']['historical']);
        $this->assertSame(1, $report['evidence']['live']);
        $this->assertSame(1, $report['views']['external']['platforms']['unknown']['families']);
        Notification::assertNothingSent();
    }

    public function test_deleting_a_family_purges_its_growth_evidence(): void
    {
        $family = Family::create(['name' => 'Delete me']);
        $this->completion($family, now()->toDateTimeString());
        $this->assertSame(2, DB::table('family_growth_events')->where('family_id', $family->id)->count());
        $family->delete();
        $this->assertDatabaseMissing('family_growth_events', ['family_id' => $family->id]);
    }

    public function test_console_report_rejects_invalid_calendar_dates_and_timezones(): void
    {
        $this->artisan('growth:report', ['--as-of' => '2026-02-30'])->assertFailed();
        $this->artisan('growth:report', ['--as-of' => '2026-09-07'])->assertFailed();
        $this->artisan('growth:report', ['--timezone' => 'Invalid/Zone'])->assertFailed();
        $this->artisan('growth:report', ['--as-of' => '2026-09-06', '--json' => true])->assertSuccessful();
    }

    private function family(CarbonImmutable|string $createdAt): Family
    {
        return Family::withoutEvents(fn () => Family::forceCreate(['name' => 'Growth fixture', 'created_at' => $createdAt, 'updated_at' => $createdAt]));
    }

    private function demoFamily(CarbonImmutable|string $createdAt): Family
    {
        return Family::withoutEvents(fn () => Family::forceCreate(['name' => 'Demo fixture', 'is_demo' => true, 'created_at' => $createdAt, 'updated_at' => $createdAt]));
    }

    private function user(Family $family, array $attributes = []): User
    {
        return User::withoutEvents(fn () => User::factory()->create(array_merge(['family_id' => $family->id, 'role' => 'parent'], $attributes)));
    }

    private function completion(Family $family, CarbonImmutable|string $at, int $subjectId = 1): void
    {
        app(FamilyGrowthRecorder::class)->record($family->id, 'goal_completed', 'goal', $subjectId, $at);
    }

    private function report(?CarbonImmutable $cutoff = null): array
    {
        return app(FamilyGrowthReportService::class)->build($cutoff ?? CarbonImmutable::parse('2026-09-06 00:00:00', 'Europe/Vilnius'), 'Europe/Vilnius');
    }
}
