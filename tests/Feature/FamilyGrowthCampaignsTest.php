<?php

namespace Tests\Feature;

use App\Services\FamilyGrowthReportService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FamilyGrowthCampaignsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'growth.owner_family_ids' => [], 'growth.test_family_ids' => []]);
        DB::purge('sqlite');
        $this->travelTo(CarbonImmutable::parse('2026-09-13 12:00:00', 'UTC'));
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('family_id');
            $table->string('email');
        });
        Schema::create('premium_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('family_id');
            $table->string('provider');
            $table->string('status')->default('active');
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
        });
        Schema::create('family_growth_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('family_id');
            $table->string('event');
            $table->string('provenance')->default('live');
            $table->dateTime('occurred_at');
        });
        Schema::create('family_campaign_attributions', function (Blueprint $table) {
            $table->unsignedBigInteger('family_id')->primary();
            $table->string('campaign_code');
            $table->string('variant_code');
            $table->string('attribution_rule');
            $table->dateTime('created_at');
        });
        Schema::create('verified_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('family_id');
            $table->string('provider')->default('stripe');
            $table->decimal('amount')->default(4);
            $table->dateTime('paid_at');
            $table->dateTime('refunded_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        $this->travelBack();
        parent::tearDown();
    }

    public function test_campaign_totals_weight_families_and_keep_young_families_out_of_retention_denominators(): void
    {
        foreach (range(1, 4) as $id) {
            $this->family($id);
            $this->attribute($id, $id === 1 ? 'clear_agreement' : 'visible_effort');
        }
        $this->family(5, '2026-09-12 12:00:00');
        $this->attribute(5);
        foreach (['2026-08-02', '2026-08-08', '2026-08-22'] as $at) {
            $this->event(1, 'goal_completed', $at);
            $this->event(2, 'goal_completed', $at);
        }
        foreach (['child_created', 'goal_created', 'goal_completed', 'reward_approved'] as $event) {
            $this->event(5, $event, '2026-09-12 13:00:00');
        }

        $view = $this->report()['views']['external'];
        $campaign = $view['campaigns']['lt_family_start_01'];
        $variants = $view['campaign_variants']['lt_family_start_01'];
        $this->assertSame(5, $campaign['families']);
        $this->assertSame(3, $campaign['goal_completed']);
        $this->assertSame(1, $campaign['reward_approved']);
        foreach (['first72', 'w2', 'w4'] as $metric) {
            $this->assertSame(['eligible' => 4, 'active' => 2, 'rate' => 50.0], $campaign[$metric]);
            $this->assertSame(['eligible' => 1, 'active' => 1, 'rate' => 100.0], $variants['clear_agreement'][$metric]);
            $this->assertSame(['eligible' => 3, 'active' => 1, 'rate' => 33.3], $variants['visible_effort'][$metric]);
        }
    }

    public function test_all_campaign_and_variant_groups_respect_owner_demo_and_test_precedence(): void
    {
        config(['growth.owner_family_ids' => [2, 3, 4], 'growth.test_family_ids' => [3, 4]]);
        foreach (range(1, 4) as $id) {
            $this->family($id);
            $this->attribute($id);
            $this->event($id, 'goal_completed', '2026-08-02');
        }
        DB::table('families')->where('id', 4)->update(['is_demo' => true]);

        foreach (['real' => 2, 'external' => 1, 'owner' => 1, 'test' => 1, 'demo' => 1, 'all' => 4] as $segment => $count) {
            $view = $this->report()['views'][$segment];
            $this->assertSame($count, $view['campaigns']['lt_family_start_01']['families'], $segment);
            $this->assertSame($count, $view['campaign_variants']['lt_family_start_01']['clear_agreement']['first72']['active'], $segment);
            $this->assertSame(0, $view['campaign_variants']['lt_family_start_01']['visible_effort']['families']);
        }
    }

    public function test_missing_invalid_and_future_attribution_stays_unknown_without_exposing_raw_codes(): void
    {
        foreach (range(1, 5) as $id) {
            $this->family($id);
        }
        $this->attribute(2, 'private-child-name');
        $this->attribute(3, 'clear_agreement', ['campaign_code' => 'private-email@example.test']);
        $this->attribute(4, 'clear_agreement', ['attribution_rule' => 'unreviewed']);
        $this->attribute(5, 'clear_agreement', ['created_at' => '2026-09-13 00:00:00']);

        $report = $this->report();
        $this->assertSame(['unknown'], array_keys($report['views']['real']['campaigns']));
        $this->assertSame(5, $report['views']['real']['campaigns']['unknown']['families']);
        foreach (['private-child-name', 'private-email@example.test', 'family_id', 'user_id', 'rows'] as $private) {
            $this->assertStringNotContainsString($private, json_encode($report));
        }
    }

    public function test_missing_data_sources_are_distinct_from_zero_results(): void
    {
        $this->family(1);
        Schema::drop('family_campaign_attributions');
        Schema::drop('verified_payments');
        Schema::dropIfExists('inactivity_reasons');
        $report = $this->report();
        $this->assertSame(['campaign_attributions' => false, 'verified_payments' => false, 'inactivity_reasons' => false], $report['data_sources']);
        $this->assertSame(1, $report['views']['real']['summary']['families']);
    }

    public function test_confirmed_payments_count_unique_families_by_cutoff_without_premium_flags(): void
    {
        foreach (range(1, 7) as $id) {
            $this->family($id);
            $this->attribute($id);
        }
        foreach ([[], [], ['provider' => 'revenuecat']] as $attributes) {
            $this->payment(1, $attributes);
        }
        $this->payment(2, ['amount' => 0]);
        $this->payment(3, ['refunded_at' => '2026-09-13 01:00:00']);
        $this->payment(4, ['paid_at' => '2026-09-13 00:00:00']);
        $this->payment(5, ['provider' => 'manual']);
        $this->payment(6, ['paid_at' => '2026-07-31 00:00:00']);
        DB::table('premium_subscriptions')->insert(['family_id' => 7, 'provider' => 'manual']);

        $view = $this->report()['views']['real'];
        $this->assertSame(1, $view['campaigns']['lt_family_start_01']['paid_families']);
        $this->assertSame(1, $view['campaign_variants']['lt_family_start_01']['clear_agreement']['paid_families']);
        $this->assertSame(1, $view['premium_now']['granted']);
    }

    public function test_campaign_windows_exclude_upper_boundaries_and_future_registrations(): void
    {
        $this->family(1);
        $this->attribute(1);
        $this->family(2, '2026-09-13 00:00:00');
        $this->attribute(2);
        foreach (['2026-08-04', '2026-08-15', '2026-08-29', '2026-09-13'] as $at) {
            $this->event(1, 'goal_completed', $at);
        }
        $campaign = $this->report()['views']['real']['campaigns']['lt_family_start_01'];
        $this->assertSame(1, $campaign['families']);
        $this->assertSame(3, $campaign['completions']);
        foreach (['first72', 'w2', 'w4'] as $metric) {
            $this->assertSame(['eligible' => 1, 'active' => 0, 'rate' => 0.0], $campaign[$metric]);
        }
    }

    private function family(int $id, string $at = '2026-08-01 00:00:00'): void
    {
        DB::table('families')->insert(['id' => $id, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function attribute(int $familyId, string $variant = 'clear_agreement', array $overrides = []): void
    {
        DB::table('family_campaign_attributions')->insert(array_replace([
            'family_id' => $familyId, 'campaign_code' => 'lt_family_start_01', 'variant_code' => $variant,
            'attribution_rule' => 'session_last_touch_30d_v1', 'created_at' => '2026-08-01 00:00:00',
        ], $overrides));
    }

    private function event(int $familyId, string $event, string $at): void
    {
        DB::table('family_growth_events')->insert(['family_id' => $familyId, 'event' => $event, 'occurred_at' => CarbonImmutable::parse($at)->toDateTimeString()]);
    }

    private function payment(int $familyId, array $overrides): void
    {
        DB::table('verified_payments')->insert(array_replace(['family_id' => $familyId, 'paid_at' => '2026-09-01 12:00:00'], $overrides));
    }

    private function report(): array
    {
        return app(FamilyGrowthReportService::class)->build(CarbonImmutable::parse('2026-09-13 00:00:00', 'UTC'));
    }
}
