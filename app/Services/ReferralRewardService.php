<?php

namespace App\Services;

use App\Models\Family;
use App\Models\PremiumSubscription;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReferralRewardService
{
    public function recordPending(Family $referredFamily, string $referralCode): ?Referral
    {
        $referralCode = strtoupper(trim($referralCode));
        if ($referralCode === '') {
            return null;
        }

        $referrerFamily = Family::query()
            ->where('referral_code', $referralCode)
            ->first();

        if (! $referrerFamily || $referrerFamily->is($referredFamily)) {
            return null;
        }

        return Referral::query()->firstOrCreate(
            ['referred_family_id' => $referredFamily->id],
            [
                'referrer_family_id' => $referrerFamily->id,
                'referral_code' => $referralCode,
                'status' => 'pending',
            ],
        );
    }

    public function rewardForVerifiedUser(User $user): void
    {
        if (! $user->hasVerifiedEmail() || $user->role !== 'parent' || ! $user->family_id) {
            return;
        }

        $referralIds = Referral::query()
            ->where('status', 'pending')
            ->where(function ($query) use ($user) {
                $query->where('referred_family_id', $user->family_id)
                    ->orWhere('referrer_family_id', $user->family_id);
            })
            ->pluck('id');

        foreach ($referralIds as $referralId) {
            $this->rewardPending((int) $referralId);
        }
    }

    private function rewardPending(int $referralId): void
    {
        DB::transaction(function () use ($referralId): void {
            $referral = Referral::query()->lockForUpdate()->find($referralId);
            if (! $referral || $referral->status !== 'pending') {
                return;
            }

            $families = Family::query()
                ->whereIn('id', [$referral->referrer_family_id, $referral->referred_family_id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $referrerFamily = $families->get($referral->referrer_family_id);
            $referredFamily = $families->get($referral->referred_family_id);

            if (! $referrerFamily || ! $referredFamily) {
                return;
            }

            if (! $this->hasVerifiedParent($referrerFamily) || ! $this->hasVerifiedParent($referredFamily)) {
                return;
            }

            $eligible = ! $referrerFamily->last_referral_rewarded_at
                || $referrerFamily->last_referral_rewarded_at->lt(now()->subMonths(3));

            if (! $eligible) {
                $referral->update(['status' => 'cooldown']);

                return;
            }

            $referrerFamily->update(['last_referral_rewarded_at' => now()]);

            $this->grantPremium($referrerFamily, $referral->id);
            $this->grantPremium($referredFamily, $referral->id);

            $referral->update([
                'status' => 'rewarded',
                'rewarded_at' => now(),
            ]);
        });
    }

    private function hasVerifiedParent(Family $family): bool
    {
        return $family->users()
            ->where('role', 'parent')
            ->whereNotNull('email_verified_at')
            ->exists();
    }

    private function grantPremium(Family $family, int $referralId): void
    {
        $now = now();
        $active = $family->premiumSubscriptions()->active()->orderByDesc('ends_at')->first();
        $referralSubscription = $family->premiumSubscriptions()
            ->where('provider', 'referral')
            ->orderByDesc('ends_at')
            ->first();

        $base = $active?->ends_at && $active->ends_at->gt($now)
            ? $active->ends_at->copy()
            : $now->copy();

        if ($referralSubscription?->ends_at && $referralSubscription->ends_at->gt($base)) {
            $base = $referralSubscription->ends_at->copy();
        }

        $endsAt = $base->addMonth();

        if ($referralSubscription) {
            $metadata = $referralSubscription->metadata ?? [];
            $metadata['last_referral_id'] = $referralId;

            $referralSubscription->update([
                'status' => 'active',
                'ends_at' => $endsAt,
                'started_at' => $referralSubscription->started_at ?? $now,
                'metadata' => $metadata,
            ]);
        } else {
            PremiumSubscription::query()->create([
                'family_id' => $family->id,
                'provider' => 'referral',
                'plan_name' => 'referral_bonus',
                'status' => 'active',
                'started_at' => $now,
                'ends_at' => $endsAt,
                'metadata' => ['last_referral_id' => $referralId],
            ]);
        }

        $family->update(['is_premium' => true]);
        $family->users()->update(['is_premium' => true]);
    }
}
