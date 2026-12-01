<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\Family;
use App\Models\User;
use App\Services\RewardProgressService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RewardProgressPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reward_progress_queries_do_not_grow_with_each_child(): void
    {
        $family = Family::create(['name' => 'Large family']);
        $parent = User::factory()->create(['role' => 'parent', 'family_id' => $family->id]);
        $kids = User::factory()->count(10)->create(['role' => 'kid', 'family_id' => $family->id]);
        $award = Award::create([
            'family_id' => $family->id, 'title' => 'Movie', 'price_lemo' => 10, 'created_by' => $parent->id,
        ]);
        $privateAward = Award::create([
            'family_id' => $family->id, 'title' => 'Private reward', 'price_lemo' => 5, 'created_by' => $parent->id,
        ]);
        $privateAward->recipients()->attach($kids->first()->id);
        app(WalletService::class)->credit($kids->first()->id, 4);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $rows = collect(app(RewardProgressService::class)->forUser($parent))->keyBy('child_id');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(10, $rows);
        $this->assertSame($privateAward->id, $rows[$kids->first()->id]['award_id']);
        $this->assertSame(4, $rows[$kids->first()->id]['balance']);
        $this->assertSame($award->id, $rows[$kids->last()->id]['award_id']);
        $this->assertLessThanOrEqual(6, count($queries));
    }
}
