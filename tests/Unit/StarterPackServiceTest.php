<?php

namespace Tests\Unit;

use App\Models\Award;
use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Services\StarterPackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * College work scaffold.
 *
 * Planned tests:
 * - test_catalog_for_parent_with_kids_returns_available_packs
 * - test_catalog_for_parent_without_kids_returns_empty_array
 * - test_install_for_creates_goals_for_every_kid_in_family
 * - test_install_for_creates_family_awards_once
 * - test_install_for_rejects_unknown_pack_id
 */
class StarterPackServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('lt');
    }

    public function test_catalog_for_parent_with_kids_returns_available_packs(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);
        $this->createKid($family, ['name' => 'Arielė']);

        $catalog = $this->service()->catalogFor($parent);

        $this->assertCount(3, $catalog);
        $this->assertSame(
            ['calm_mornings', 'helpful_at_home', 'homework_flow'],
            array_column($catalog, 'id')
        );

        $first = $catalog[0];

        $this->assertSame('Ramesni rytai', $first['title']);
        $this->assertSame('Geriausia 5-10 m.', $first['age_label']);
        $this->assertSame(5, $first['goal_count']);
        $this->assertSame(3, $first['reward_count']);
        $this->assertCount(5, $first['goals']);
        $this->assertCount(3, $first['awards']);
        $this->assertSame('Atsikelti laiku', $first['goals'][0]);
        $this->assertSame('15 min. papildomo ekrano laiko', $first['awards'][0]);
    }

    public function test_catalog_for_parent_without_kids_returns_empty_array(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);

        $catalog = $this->service()->catalogFor($parent);

        $this->assertSame([], $catalog);
    }

    public function test_install_for_creates_goals_for_every_kid_in_family(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);
        $kidA = $this->createKid($family, ['name' => 'Arielė']);
        $kidB = $this->createKid($family, ['name' => 'Ieva']);

        $result = $this->service()->installFor($parent, 'calm_mornings');

        $this->assertSame(10, $result['created_goals']);
        $this->assertSame(3, $result['created_awards']);
        $this->assertSame(10, $this->countGoalsForFamily($family));

        $this->assertSame(5, Goal::query()->where('family_id', $family->id)->where('child_id', $kidA->id)->count());
        $this->assertSame(5, Goal::query()->where('family_id', $family->id)->where('child_id', $kidB->id)->count());
        $this->assertSame(10, Goal::query()->where('family_id', $family->id)->where('status', Goal::STATUS_ACTIVE)->count());

        $this->assertDatabaseHas('goals', [
            'family_id' => $family->id,
            'child_id' => $kidA->id,
            'title' => 'Atsikelti laiku',
            'target_lemo' => 5,
            'status' => Goal::STATUS_ACTIVE,
        ]);
    }

    public function test_install_for_creates_family_awards_once(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);
        $this->createKid($family, ['name' => 'Arielė']);
        $this->createKid($family, ['name' => 'Ieva']);

        $firstInstall = $this->service()->installFor($parent, 'calm_mornings');
        $secondInstall = $this->service()->installFor($parent, 'calm_mornings');

        $this->assertSame(3, $firstInstall['created_awards']);
        $this->assertSame(0, $secondInstall['created_awards']);
        $this->assertSame(3, $this->countAwardsForFamily($family));

        $this->assertDatabaseHas('awards', [
            'family_id' => $family->id,
            'title' => '15 min. papildomo ekrano laiko',
            'price_lemo' => 10,
        ]);
    }

    public function test_install_for_rejects_unknown_pack_id(): void
    {
        $family = $this->createFamily();
        $parent = $this->createParent($family);
        $this->createKid($family);

        $this->expectException(ValidationException::class);

        $this->service()->installFor($parent, 'missing_pack');
    }

    protected function service(): StarterPackService
    {
        return app(StarterPackService::class);
    }

    protected function createFamily(array $attributes = []): Family
    {
        return Family::query()->create(array_merge([
            'name' => 'Starter Pack Family',
            'default_locale' => 'lt',
            'is_premium' => false,
        ], $attributes));
    }

    protected function createParent(Family $family, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Parent User',
            'role' => 'parent',
            'family_id' => $family->id,
        ], $attributes));
    }

    protected function createKid(Family $family, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => 'Kid User',
            'role' => 'kid',
            'family_id' => $family->id,
            'timezone' => 'UTC',
        ], $attributes));
    }

    protected function countGoalsForFamily(Family $family): int
    {
        return Goal::query()->where('family_id', $family->id)->count();
    }

    protected function countAwardsForFamily(Family $family): int
    {
        return Award::query()->where('family_id', $family->id)->count();
    }
}
