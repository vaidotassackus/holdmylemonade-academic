<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Goal;
use App\Models\User;
use App\Support\DemoFamily;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoFamilyReportFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_family_scopes_split_demo_and_real_families(): void
    {
        $real = Family::forceCreate(['name' => 'Real']);
        $demo = Family::forceCreate(['name' => 'Demo Family', 'is_demo' => true]);

        $this->assertSame([$real->id], Family::query()->notDemo()->pluck('id')->all());
        $this->assertSame([$demo->id], Family::query()->demo()->pluck('id')->all());
    }

    public function test_model_scope_drops_demo_rows_and_keeps_rows_without_a_family(): void
    {
        $real = Family::forceCreate(['name' => 'Real']);
        $demo = Family::forceCreate(['name' => 'Demo Family', 'is_demo' => true]);

        $realParent = User::factory()->create(['role' => 'parent', 'family_id' => $real->id]);
        // Not a demo address: the family mark decides, not the email.
        $demoKid = User::factory()->create(['role' => 'kid', 'family_id' => $demo->id]);
        $familyless = User::factory()->create(['role' => 'parent', 'family_id' => null]);

        $this->assertEqualsCanonicalizing(
            [$realParent->id, $familyless->id],
            User::query()->withoutDemoFamilies()->pluck('id')->all(),
        );
        $this->assertSame(1, User::query()->withoutDemoFamilies()->where('role', 'parent')->whereNotNull('family_id')->count());
        $this->assertSame(0, User::query()->withoutDemoFamilies()->whereKey($demoKid->id)->count());
    }

    public function test_the_same_filter_works_on_plain_and_joined_queries(): void
    {
        $real = Family::forceCreate(['name' => 'Real']);
        $demo = Family::forceCreate(['name' => 'Demo Family', 'is_demo' => true]);

        foreach ([$real, $demo] as $family) {
            $kid = User::factory()->create(['role' => 'kid', 'family_id' => $family->id]);
            Goal::query()->create([
                'family_id' => $family->id,
                'child_id' => $kid->id,
                'title' => 'Goal',
                'target_lemo' => 1,
                'progress_lemo' => 0,
                'status' => Goal::STATUS_ACTIVE,
                'created_by' => $kid->id,
            ]);
        }

        $plain = DemoFamily::excludeFrom(DB::table('goals'))->pluck('family_id')->all();
        $this->assertSame([$real->id], array_map('intval', $plain));

        // With a join the column has to be qualified, which the model scope does.
        $joined = Goal::query()
            ->join('users as kids', 'kids.id', '=', 'goals.child_id')
            ->withoutDemoFamilies()
            ->pluck('goals.family_id')
            ->all();
        $this->assertSame([$real->id], array_map('intval', $joined));
    }
}
