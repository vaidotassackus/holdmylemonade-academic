<?php

namespace Tests\Feature\Api;

use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Starter packs, the FAQ and the family's invite code for the native app.
 */
class NativeStarterPacksFaqReferralTest extends TestCase
{
    use RefreshDatabase;

    private Family $family;

    private User $parent;

    private User $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::query()->create(['name' => 'Pack Family']);
        $this->parent = User::factory()->create([
            'role' => 'parent',
            'family_id' => $this->family->id,
            'onboarding_completed_at' => now(),
        ]);
        FamilyMember::query()->create([
            'user_id' => $this->parent->id,
            'family_id' => $this->family->id,
            'role_in_family' => 'mother',
            'is_primary' => true,
        ]);
        $this->kid = User::factory()->create([
            'role' => 'kid',
            'family_id' => $this->family->id,
            'username' => 'pack-kid',
        ]);
    }

    public function test_parent_lists_and_installs_a_starter_pack(): void
    {
        Sanctum::actingAs($this->parent);

        $packs = $this->getJson('/api/v1/starter-packs')
            ->assertOk()
            ->assertJsonStructure(['packs' => [['id', 'title', 'lead', 'goal_count', 'reward_count', 'goals', 'awards']]])
            ->json('packs');
        $this->assertNotEmpty($packs);
        $pack = $packs[0];

        $this->postJson("/api/v1/starter-packs/{$pack['id']}/install")
            ->assertOk()
            ->assertJsonPath('created_goals', $pack['goal_count'])
            ->assertJsonPath('created_awards', $pack['reward_count']);

        $this->assertDatabaseCount('goals', $pack['goal_count']);
        $this->assertDatabaseHas('goals', ['child_id' => $this->kid->id, 'status' => 'active']);

        // A second tap adds nothing twice.
        $this->postJson("/api/v1/starter-packs/{$pack['id']}/install")
            ->assertOk()
            ->assertJsonPath('created_goals', 0)
            ->assertJsonPath('created_awards', 0);
    }

    public function test_starter_packs_refuse_unknown_packs_and_kids(): void
    {
        Sanctum::actingAs($this->parent);
        $this->postJson('/api/v1/starter-packs/not-a-pack/install')->assertStatus(422);

        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/starter-packs')->assertForbidden();
        $this->postJson('/api/v1/starter-packs/calm_mornings/install')->assertForbidden();
        $this->assertDatabaseCount('goals', 0);
    }

    public function test_a_family_without_kids_has_no_packs_to_offer(): void
    {
        $this->kid->delete();
        Sanctum::actingAs($this->parent);

        $this->getJson('/api/v1/starter-packs')->assertOk()->assertJsonCount(0, 'packs');
    }

    public function test_faq_answers_in_the_request_language_without_html(): void
    {
        Sanctum::actingAs($this->kid);

        $response = $this->getJson('/api/v1/faq', ['X-HML-Client' => 'HoldMyLemonadeNative/ios', 'Accept-Language' => 'lt'])
            ->assertOk()
            ->assertJsonPath('locale', 'lt')
            ->assertJsonStructure(['categories' => [['id', 'label', 'questions' => [['id', 'title', 'body']]]]]);

        $questions = collect($response->json('categories'))->flatMap(fn ($category) => $category['questions']);
        $this->assertCount(15, $questions);
        foreach ($questions as $question) {
            $this->assertStringNotContainsString('<', $question['body']);
            $this->assertStringNotContainsString('faq.q.', $question['title']);
        }
        $this->assertTrue($questions->contains(fn ($question) => str_contains($question['body'], '**')));
    }

    public function test_profile_carries_the_invite_code_for_parents_only(): void
    {
        Sanctum::actingAs($this->parent);

        $referral = $this->getJson('/api/v1/me')->assertOk()->json('family.referral');
        $this->assertNotEmpty($referral['code']);
        $this->assertStringEndsWith('/register?ref='.$referral['code'], $referral['link']);
        $this->assertNull($referral['cooldown_until']);
        $this->assertSame($referral['code'], $this->family->fresh()->referral_code);

        Sanctum::actingAs($this->kid);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('family.referral', null);
    }
}
