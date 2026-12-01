<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use App\Services\FamilyGrowthRecorder;
use App\Services\FamilyGrowthReportService;
use App\Support\GrowthLanding;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class FamilyGrowthLandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 12:00:00', 'UTC'));
        config(['growth.owner_family_ids' => [], 'growth.test_family_ids' => [], 'growth.timezone' => 'Europe/Vilnius']);
    }

    public function test_route_names_map_to_landing_types(): void
    {
        foreach ([
            'home' => 'home', 'home.lt' => 'home', 'home.de' => 'home',
            'articles.show' => 'article', 'articles.show.de' => 'article',
            'articles.index.lt' => 'article_index', 'articles.category' => 'article_index',
            'static.smart-goal-generator.lt' => 'tool', 'static.how-it-works' => 'page', 'static.chore-chart.de' => 'page',
            'ai-visibility.joon-alternatives' => 'comparison', 'meta-campaign.show.lt' => 'campaign_page',
            'register' => null, 'login' => null, 'dashboard' => null, 'demo.start' => null, '' => null,
        ] as $route => $type) {
            $this->assertSame($type, GrowthLanding::typeForRoute($route), $route);
        }
        $this->assertNull(GrowthLanding::typeForRoute(null));
    }

    public function test_the_first_public_page_of_a_guest_is_remembered_without_its_query_string(): void
    {
        $this->get('/alternatives/joon?utm_source=meta&utm_campaign=secret_code&fbclid=abc123')
            ->assertOk()
            ->assertSessionHas(GrowthLanding::SESSION_KEY, ['type' => 'comparison', 'path' => '/alternatives/joon']);

        // A later page of the same session does not replace the first one.
        $this->get('/lt')->assertOk()
            ->assertSessionHas(GrowthLanding::SESSION_KEY, ['type' => 'comparison', 'path' => '/alternatives/joon']);
    }

    public function test_tool_and_home_pages_are_told_apart(): void
    {
        $this->get('/tools/smart-goal-generator-for-kids')->assertOk()
            ->assertSessionHas(GrowthLanding::SESSION_KEY, ['type' => 'tool', 'path' => '/tools/smart-goal-generator-for-kids']);
        $this->flushSession();
        $this->get('/lt')->assertOk()->assertSessionHas(GrowthLanding::SESSION_KEY, ['type' => 'home', 'path' => '/lt']);
    }

    public function test_sign_in_pages_missing_pages_and_signed_in_users_leave_no_landing(): void
    {
        $this->get('/register')->assertSessionMissing(GrowthLanding::SESSION_KEY);
        $this->get('/learn/no-such-article-here')->assertNotFound()->assertSessionMissing(GrowthLanding::SESSION_KEY);

        $parent = User::withoutEvents(fn () => User::factory()->create(['family_id' => $this->family('2026-12-01')->id, 'role' => 'parent']));
        $this->actingAs($parent)->get('/alternatives/joon')->assertSessionMissing(GrowthLanding::SESSION_KEY);
    }

    public function test_a_tampered_session_value_is_ignored(): void
    {
        foreach ([
            ['type' => 'article', 'path' => 'https://example.test/x'],
            ['type' => 'made_up', 'path' => '/learn/x'],
            ['type' => 'article', 'path' => '/'.str_repeat('a', 200)],
            ['type' => 'article'],
            'article',
        ] as $value) {
            $this->assertNull(GrowthLanding::current($this->requestWithLanding($value)));
        }
        $this->assertSame(['type' => 'article', 'path' => '/learn/x'], GrowthLanding::current($this->requestWithLanding(['type' => 'article', 'path' => '/learn/x', 'extra' => 'dropped'])));
    }

    public function test_only_the_registration_event_carries_the_landing(): void
    {
        $family = $this->family('2026-12-05 10:00:00');
        $recorder = $this->recorderFor($this->requestWithLanding(['type' => 'article', 'path' => '/learn/daily-routine-for-kids-by-age']));

        $registered = $recorder->attributes($family->id, 'family_registered', 'family', $family->id, $family->created_at);
        $this->assertSame('article', $registered['landing_type']);
        $this->assertSame('/learn/daily-routine-for-kids-by-age', $registered['landing_path']);
        $this->assertSame('web', $registered['platform']);

        $goal = $recorder->attributes($family->id, 'goal_created', 'goal', 1, '2026-12-05 10:05:00');
        $this->assertArrayNotHasKey('landing_type', $goal);
        $this->assertArrayNotHasKey('landing_path', $goal);

        // Imports and commands have no request, so they never invent a landing.
        $historical = app(FamilyGrowthRecorder::class)->attributes($family->id, 'family_registered', 'family', $family->id, $family->created_at, 'historical');
        $this->assertArrayNotHasKey('landing_type', $historical);

        $recorder->record($family->id, 'family_registered', 'family', $family->id, $family->created_at);
        $this->assertDatabaseHas('family_growth_events', [
            'family_id' => $family->id, 'event' => 'family_registered',
            'landing_type' => 'article', 'landing_path' => '/learn/daily-routine-for-kids-by-age',
        ]);
    }

    public function test_report_groups_families_by_landing_type_and_page(): void
    {
        $routine = '/learn/daily-routine-for-kids-by-age';
        $fixtures = [
            ['2026-12-01 08:00:00', 'article', $routine, true],
            ['2026-12-02 08:00:00', 'article', $routine, false],
            ['2026-12-02 09:00:00', 'article', '/de/artikel/smart-ziele-fuer-kinder-beispiele', false],
            ['2026-12-03 08:00:00', 'home', '/lt', true],
            ['2026-12-03 09:00:00', null, null, false],
        ];
        foreach ($fixtures as [$createdAt, $type, $path, $completed]) {
            $family = $this->family($createdAt);
            DB::table('family_growth_events')->insert(array_merge(
                app(FamilyGrowthRecorder::class)->attributes($family->id, 'family_registered', 'family', $family->id, $family->created_at),
                ['platform' => $type ? 'web' : 'android_v2', 'landing_type' => $type, 'landing_path' => $path],
            ));
            if ($completed) {
                app(FamilyGrowthRecorder::class)->record($family->id, 'goal_completed', 'goal', $family->id, CarbonImmutable::parse($createdAt)->addHour());
            }
        }

        $view = $this->report()['views']['external'];
        $this->assertSame(3, $view['landing_types']['article']['families']);
        $this->assertSame(1, $view['landing_types']['article']['goal_completed']);
        $this->assertSame(1, $view['landing_types']['home']['families']);
        $this->assertSame(1, $view['landing_types']['unknown']['families']);

        // Most families first, and a family without a landing is not listed as a page.
        $this->assertSame([$routine, '/de/artikel/smart-ziele-fuer-kinder-beispiele', '/lt'], array_keys($view['landing_pages']));
        $this->assertSame(2, $view['landing_pages'][$routine]['families']);
        $this->assertSame(1, $view['landing_pages'][$routine]['goal_completed']);
        $this->assertArrayHasKey('landing', $this->report()['definitions']);
    }

    public function test_finishing_or_skipping_onboarding_is_recorded_once_per_parent(): void
    {
        $finished = $this->family('2026-12-01 08:00:00');
        $skipped = $this->family('2026-12-01 09:00:00');
        $untouched = $this->family('2026-12-01 10:00:00');
        $finisher = User::withoutEvents(fn () => User::factory()->create(['family_id' => $finished->id, 'role' => 'parent', 'onboarding_completed_at' => null]));
        $skipper = User::withoutEvents(fn () => User::factory()->create(['family_id' => $skipped->id, 'role' => 'parent', 'onboarding_completed_at' => null]));
        User::withoutEvents(fn () => User::factory()->create(['family_id' => $untouched->id, 'role' => 'parent', 'onboarding_completed_at' => null]));

        // Before the report's cutoff: the event takes the time stored on the parent.
        $finisher->forceFill(['onboarding_completed_at' => '2026-12-02 10:00:00', 'onboarding_step' => 5])->save();
        // Saving again, or changing the time later, adds nothing.
        $finisher->forceFill(['onboarding_completed_at' => '2026-12-02 10:01:00'])->save();
        $skipper->forceFill(['onboarding_skipped_at' => '2026-12-02 11:00:00'])->save();

        $this->assertSame(1, DB::table('family_growth_events')->where('event', 'onboarding_completed')->count());
        $this->assertSame(1, DB::table('family_growth_events')->where('event', 'onboarding_skipped')->where('family_id', $skipped->id)->count());

        $summary = $this->report()['views']['external']['summary'];
        $this->assertSame(3, $summary['families']);
        $this->assertSame(1, $summary['onboarding_completed']);
        $this->assertSame(1, $summary['onboarding_skipped']);
        $this->assertSame(0, $summary['award_created']);
    }

    private function family(string $createdAt): Family
    {
        return Family::withoutEvents(fn () => Family::forceCreate(['name' => 'Landing fixture', 'created_at' => $createdAt, 'updated_at' => $createdAt]));
    }

    private function requestWithLanding(mixed $landing): Request
    {
        $request = Request::create('/register', 'POST');
        $session = app('session')->driver('array');
        $session->put(GrowthLanding::SESSION_KEY, $landing);
        $request->setLaravelSession($session);

        return $request;
    }

    private function recorderFor(Request $request): FamilyGrowthRecorder
    {
        return new class($request) extends FamilyGrowthRecorder
        {
            public function __construct(private Request $fake) {}

            protected function liveRequest(string $provenance): ?Request
            {
                return $provenance === 'live' ? $this->fake : null;
            }
        };
    }

    private function report(): array
    {
        return app(FamilyGrowthReportService::class)->build(CarbonImmutable::parse('2026-12-06 00:00:00', 'Europe/Vilnius'), 'Europe/Vilnius');
    }
}
