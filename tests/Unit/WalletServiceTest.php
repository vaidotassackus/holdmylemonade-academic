<?php

namespace Tests\Unit;

use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_and_debit_update_balance(): void
    {
        $user = User::factory()->create();
        $wallet = app(WalletService::class);

        $wallet->credit($user->id, 15, 'seed');
        $wallet->debit($user->id, 4, 'spend');

        $this->assertSame(11, $wallet->getBalance($user->id));
        $this->assertSame(2, WalletTransaction::query()->where('user_id', $user->id)->count());
    }

    public function test_transfer_creates_balanced_transactions(): void
    {
        $from = User::factory()->create();
        $to = User::factory()->create();
        $wallet = app(WalletService::class);

        $wallet->credit($from->id, 30, 'initial');
        $wallet->transfer($from->id, $to->id, 10, 'family_transfer');

        $this->assertSame(20, $wallet->getBalance($from->id));
        $this->assertSame(10, $wallet->getBalance($to->id));
        $this->assertSame(2, WalletTransaction::query()
            ->whereIn('user_id', [$from->id, $to->id])
            ->where('reason', 'like', 'family_transfer:%')
            ->count());
    }

    public function test_credit_rejects_non_positive_amount(): void
    {
        $user = User::factory()->create();
        $wallet = app(WalletService::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('credit amount must be > 0');

        $wallet->credit($user->id, 0, 'invalid');
    }

    public function test_debit_rejects_non_positive_amount(): void
    {
        $user = User::factory()->create();
        $wallet = app(WalletService::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('debit amount must be > 0');

        $wallet->debit($user->id, 0, 'invalid');
    }
}
