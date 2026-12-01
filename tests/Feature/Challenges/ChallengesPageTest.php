<?php

namespace Tests\Feature\Challenges;

use App\Models\DailyCompletion;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChallengesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_family_challenges_include_each_kids_contribution_and_status(): void
    {
        $this->travelTo(Carbon::parse('2026-09-02 12:00:00'));

        $family = Family::query()->create(['name' => 'Challenge Family']);
        $family->premiumSubscriptions()->create([
            'status' => 'active',
            'started_at' => now()->subDay(),
        ]);

        $parent = User::factory()->create([
            'name' => 'Parent',
            'role' => 'parent',
            'family_id' => $family->id,
            'onboarding_completed_at' => now(),
        ]);
        $ada = User::factory()->create([
            'name' => 'Ada',
            'role' => 'kid',
            'family_id' => $family->id,
            'avatar_path' => 'avatars/ada.jpg',
        ]);
        $ben = User::factory()->create([
            'name' => 'Ben',
            'role' => 'kid',
            'family_id' => $family->id,
        ]);

        Goal::query()->create([
            'family_id' => $family->id,
            'child_id' => $ada->id,
            'created_by' => $parent->id,
            'title' => 'Ada contribution',
            'target_lemo' => 1,
            'progress_lemo' => 1,
            'status' => Goal::STATUS_COMPLETED,
            'completed_at' => Carbon::parse('2026-09-01 10:00:00'),
        ]);

        foreach (['2026-08-31', '2026-09-01'] as $date) {
            DailyCompletion::query()->create([
                'user_id' => $ada->id,
                'completion_date' => $date,
            ]);
        }
        DailyCompletion::query()->create([
            'user_id' => $ben->id,
            'completion_date' => '2026-08-31',
        ]);

        $this->actingAs($parent)
            ->get('/challenges')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Challenges/Index')
                ->has('challenges', 3)
                ->where('kidsCount', 2)
                ->where('challenges.0.type', 'team_sprint')
                ->where('challenges.0.members.0.name', 'Ada')
                ->where('challenges.0.members.0.progress_count', 1)
                ->where('challenges.0.members.0.status', 'completed')
                ->where('challenges.0.members.0.avatar_url', fn ($url) => str_ends_with($url, '/family-media/avatars/ada.jpg'))
                ->where('challenges.0.members.0.days.0.status', 'idle')
                ->where('challenges.0.members.0.days.1.date', '2026-09-01')
                ->where('challenges.0.members.0.days.1.status', 'completed')
                ->where('challenges.0.members.0.days.2.status', 'today')
                ->where('challenges.0.members.1.name', 'Ben')
                ->where('challenges.0.members.1.progress_count', 0)
                ->where('challenges.0.members.1.status', 'in_progress')
                ->where('challenges.0.members.0.initial_slots', 6)
                ->where('challenges.0.members.1.initial_slots', 6)
                ->where('challenges.1.type', 'weekly_streak')
                ->where('challenges.1.members.0.progress_count', 2)
                ->where('challenges.1.members.0.status', 'in_progress')
                ->where('challenges.1.members.0.days.0.status', 'completed')
                ->where('challenges.1.members.0.days.1.status', 'completed')
                ->where('challenges.1.members.0.days.2.status', 'today')
                ->where('challenges.1.members.1.progress_count', 1)
                ->where('challenges.1.members.1.status', 'failed')
                ->where('challenges.1.members.1.days.1.status', 'missed')
                ->where('challenges.2.members.0.days.0.status', 'inactive')
                ->where('challenges.2.members.0.days.5.status', 'upcoming')
                ->where('challenges.2.members.0.initial_slots', 4)
                ->where('challenges.2.members.1.initial_slots', 4)
            );
    }
}
