<?php

namespace Tests\Feature\Notifications;

use App\Models\Family;
use App\Models\User;
use App\Notifications\ReengagementGoalSuggestionNotification;
use App\Services\FamilyGrowthReportService;
use App\Support\InactivityReason;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InactivityReasonTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_email_asks_why_with_four_signed_one_click_links(): void
    {
        [$parent] = $this->family();

        $mail = $this->mailFor($parent);

        $this->assertContains('Kas sutrukdė? Vienas paspaudimas padės mums pataisyti tai, kas trukdo:', $mail->outroLines);
        $links = collect($mail->outroLines)->filter(fn ($line) => str_contains($line, '/feedback/inactivity/'))->values();
        $this->assertCount(4, $links);
        foreach (['Neturėjome laiko', 'Vaikui nebeįdomu', 'Sunku pradėti', 'Ne tai, ko ieškojome'] as $i => $label) {
            $this->assertStringStartsWith('['.$label.'](', $links[$i]);
            $this->assertStringContainsString('signature=', $links[$i]);
        }
        // The unsubscribe line stays last.
        $this->assertStringContainsString('/unsubscribe/', (string) end($mail->outroLines));
    }

    public function test_kids_get_no_question(): void
    {
        [, $kid] = $this->family();

        $mail = $this->mailFor($kid);

        $this->assertEmpty(collect($mail->outroLines)->filter(fn ($line) => str_contains($line, '/feedback/inactivity/'))->all());
    }

    public function test_opening_the_link_stores_nothing_until_the_page_posts_the_answer(): void
    {
        [$parent] = $this->family();
        $url = InactivityReason::url($parent, 'hard_to_start');

        // A mail scanner fetches the link: nothing is recorded.
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Feedback/InactivityReason')
            ->where('reason', 'hard_to_start')
            ->where('recorded', false));
        $this->assertSame(0, DB::table('inactivity_reasons')->count());

        // The page posts it from the same browser session.
        $this->post('/feedback/inactivity')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('recorded', true));
        $this->assertDatabaseHas('inactivity_reasons', [
            'user_id' => $parent->id, 'family_id' => $parent->family_id, 'reason' => 'hard_to_start', 'source' => 'reengagement_email',
        ]);

        // A second post without a new link does nothing; a new click changes the answer.
        $this->post('/feedback/inactivity')->assertRedirect('/');
        $this->get(InactivityReason::url($parent, 'no_time'));
        $this->post('/feedback/inactivity');
        $this->assertSame(1, DB::table('inactivity_reasons')->count());
        $this->assertSame('no_time', DB::table('inactivity_reasons')->value('reason'));
    }

    public function test_tampered_expired_or_unknown_links_are_refused(): void
    {
        [$parent, $kid] = $this->family();

        $url = InactivityReason::url($parent, 'no_time');
        $this->get(str_replace('/no_time?', '/not_what_we_need?', $url))->assertForbidden();
        $this->get(str_replace('/'.$parent->id.'/', '/'.$kid->id.'/', $url))->assertForbidden();
        $this->get("/feedback/inactivity/{$parent->id}/no_time")->assertForbidden();

        $this->travel(InactivityReason::LINK_DAYS + 1)->days();
        $this->get($url)->assertForbidden();

        // A signed link for a kid opens, but nothing is stored for a kid.
        $this->travelBack();
        $this->get(InactivityReason::url($kid, 'no_time'))->assertOk();
        $this->post('/feedback/inactivity')->assertRedirect('/');
        $this->assertSame(0, DB::table('inactivity_reasons')->count());
    }

    public function test_report_counts_the_answers_per_family(): void
    {
        [$parent] = $this->family();
        [$other] = $this->family();
        InactivityReason::record($parent, 'kid_lost_interest');
        InactivityReason::record($other, 'kid_lost_interest');

        $report = app(FamilyGrowthReportService::class)->build(CarbonImmutable::now('Europe/Vilnius')->addDay()->startOfDay(), 'Europe/Vilnius');

        $this->assertTrue($report['data_sources']['inactivity_reasons']);
        $this->assertSame(2, $report['views']['all']['inactivity_reasons']['kid_lost_interest']);
        $this->assertSame(0, $report['views']['all']['inactivity_reasons']['no_time']);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function family(): array
    {
        $family = Family::query()->create(['name' => 'Reason Family']);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id, 'last_locale' => 'lt', 'onboarding_completed_at' => now()]);
        $kid = User::factory()->create(['role' => 'kid', 'family_id' => $family->id, 'last_locale' => 'lt']);

        return [$parent, $kid];
    }

    private function mailFor(User $user)
    {
        return (new ReengagementGoalSuggestionNotification(
            inactiveDays: 4, goalTitle: '15 minučių skaitymo', lemo: 2, path: '/web-goals?create=1', childName: 'Vilma',
        ))->toMail($user);
    }
}
