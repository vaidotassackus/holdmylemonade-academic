<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppReviewPromptTest extends TestCase
{
    use RefreshDatabase;

    private const NATIVE = ['HTTP_USER_AGENT' => 'Mozilla/5.0 HoldMyLemonadeApp/ios'];

    public function test_parent_in_the_app_with_three_finished_goals_is_asked(): void
    {
        [$parent, $kid] = $this->family();
        $this->completedGoals($parent, $kid, 3);

        $this->assertTrue($this->promptFor($parent));
    }

    public function test_a_family_that_has_barely_started_is_not_asked(): void
    {
        [$parent, $kid] = $this->family();
        $this->completedGoals($parent, $kid, 2);

        $this->assertFalse($this->promptFor($parent),
            'asking before the product has worked invites a rating for nothing');
    }

    public function test_the_browser_is_never_asked_to_rate_the_app(): void
    {
        [$parent, $kid] = $this->family();
        $this->completedGoals($parent, $kid, 5);

        $this->assertFalse($this->promptFor($parent, native: false));
    }

    public function test_a_child_is_never_asked(): void
    {
        [$parent, $kid] = $this->family();
        $this->completedGoals($parent, $kid, 5);

        $this->assertFalse($this->promptFor($kid));
    }

    public function test_nobody_is_asked_twice(): void
    {
        [$parent, $kid] = $this->family();
        $this->completedGoals($parent, $kid, 5);

        $this->actingAs($parent)->post('/app-review-prompt/shown')->assertNoContent();

        $this->assertNotNull($parent->fresh()->app_review_prompt_shown_at);
        // fresh(), because actingAs would otherwise hand the middleware the stale
        // in-memory user whose timestamp is still null.
        $this->assertFalse($this->promptFor($parent->fresh()));
    }

    public function test_marking_it_shown_does_not_move_an_existing_timestamp(): void
    {
        [$parent] = $this->family();
        $first = now()->subDays(30);
        $parent->forceFill(['app_review_prompt_shown_at' => $first])->save();

        $this->actingAs($parent)->post('/app-review-prompt/shown')->assertNoContent();

        $this->assertSame(
            $first->toDateTimeString(),
            $parent->fresh()->app_review_prompt_shown_at->toDateTimeString()
        );
    }

    public function test_goals_from_another_family_do_not_count(): void
    {
        [$parent] = $this->family();
        [$otherParent, $otherKid] = $this->family();
        $this->completedGoals($otherParent, $otherKid, 5);

        $this->assertFalse($this->promptFor($parent));
    }

    private function promptFor(User $user, bool $native = true): bool
    {
        $response = $this->actingAs($user)->get('/app', $native ? self::NATIVE : []);
        $response->assertSuccessful();

        return (bool) ($response->viewData('page')['props']['showAppReviewPrompt'] ?? false);
    }

    /** @return array{0: User, 1: User} */
    private function family(): array
    {
        $family = Family::create(['name' => 'Testų šeima', 'default_locale' => 'lt']);

        return [
            User::factory()->create([
                'family_id' => $family->id,
                'role' => 'parent',
                'onboarding_completed_at' => now(),
            ]),
            User::factory()->create(['family_id' => $family->id, 'role' => 'kid']),
        ];
    }

    private function completedGoals(User $parent, User $kid, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            Goal::create([
                'family_id' => $parent->family_id,
                'child_id' => $kid->id,
                'title' => 'Tikslas '.$i,
                'target_lemo' => 10,
                'progress_lemo' => 10,
                'status' => Goal::STATUS_COMPLETED,
                'created_by' => $kid->id,
                'approved_by' => $parent->id,
                'completed_at' => now(),
            ]);
        }
    }
}
