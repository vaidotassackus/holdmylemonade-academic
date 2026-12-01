<?php

namespace App\Services;

use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function getBalance(int $userId): int
    {
        return (int) WalletTransaction::where('user_id', $userId)->sum('amount');
    }

    public function credit(
        int $userId,
        int $amount,
        ?string $reason = null,
        ?int $byUserId = null,
        array $meta = [],
        ?int $submissionId = null,
    ): WalletTransaction {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('credit amount must be > 0');
        }

        return WalletTransaction::create([
            'submission_id' => $submissionId,
            'user_id' => $userId,
            'amount' => $amount,   // teigiamas
            'reason' => $reason,
            'created_by' => $byUserId,
            'meta' => $meta ?: null,
        ]);
    }

    public function debit(int $userId, int $amount, ?string $reason = null, ?int $byUserId = null, array $meta = []): WalletTransaction
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('debit amount must be > 0');
        }

        return WalletTransaction::create([
            'user_id' => $userId,
            'amount' => -$amount,  // neigiamas
            'reason' => $reason,
            'created_by' => $byUserId,
            'meta' => $meta ?: null,
        ]);
    }

    /**
     * Patogus helperis: pervesti iš A į B per 1 DB transakciją.
     */
    public function transfer(int $fromUserId, int $toUserId, int $amount, string $reasonPrefix): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('transfer amount must be > 0');
        }

        if ($fromUserId === $toUserId) {
            throw new \InvalidArgumentException('cannot transfer to the same user');
        }

        DB::transaction(function () use ($fromUserId, $toUserId, $amount, $reasonPrefix) {
            $fromBalance = (int) $this->getBalance($fromUserId);
            if ($fromBalance < $amount) {
                throw new \InvalidArgumentException('insufficient balance');
            }

            $this->debit($fromUserId, $amount, $reasonPrefix.':transfer_out', auth()->id());
            $this->credit($toUserId, $amount, $reasonPrefix.':transfer_in', auth()->id());
        });
    }
}
