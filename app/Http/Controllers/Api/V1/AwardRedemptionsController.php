<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\AwardRedemption;
use App\Models\AwardSavingGoal;
use App\Models\InfinityAward;
use App\Models\LemoTransaction;
use App\Models\User;
use App\Notifications\RewardApprovedToChild;
use App\Notifications\RewardRedeemedToParents;
use App\Services\AchievementService;
use App\Services\DashboardCache;
use App\Services\FirebasePushService;
use App\Services\WalletService;
use App\Support\AwardSavingGoalPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AwardRedemptionsController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | KID pusė
    |--------------------------------------------------------------------------
    */

    /**
     * Parduotuvė: vaikas mato tik aktyvius (nepanaudotus) šeimos apdovanojimus.
     */
    public function shop(Request $r)
    {
        $u = $r->user();
        if (! $u || $u->role !== 'kid') {
            abort(403);
        }

        $q = Award::query()
            ->where('family_id', $u->family_id)
            ->availableToChild((int) $u->id);

        // rodom tik nepanaudotus, jei yra consumed_at kolona
        if (Schema::hasColumn('awards', 'consumed_at')) {
            $q->whereNull('consumed_at');
        }

        $awards = $q->latest()->get();
        $goal = AwardSavingGoal::query()
            ->with('award')
            ->where('family_id', $u->family_id)
            ->where('child_id', $u->id)
            ->first();

        return response()->json([
            'awards' => $awards,
            'saving_goal' => AwardSavingGoalPresenter::fromGoal(
                $goal,
                (int) app(WalletService::class)->getBalance((int) $u->id)
            ),
        ]);
    }

    public function setSavingGoal(Request $r, Award $award)
    {
        $u = $r->user();
        if (! $u || $u->role !== 'kid') {
            return response()->json(['message' => __('app.award_redemption.kid_only')], 403);
        }

        if (! AwardSavingGoalPresenter::awardIsAvailable($award, (int) $u->family_id, (int) $u->id)) {
            return response()->json(['message' => __('app.award_redemption.not_found')], 404);
        }

        $goal = AwardSavingGoal::query()->updateOrCreate(
            ['child_id' => $u->id],
            [
                'family_id' => $u->family_id,
                'award_id' => $award->id,
            ],
        )->load('award');

        $this->forgetDashboardCaches((int) $u->family_id, (int) $u->id);

        return response()->json([
            'saving_goal' => AwardSavingGoalPresenter::fromGoal(
                $goal,
                (int) app(WalletService::class)->getBalance((int) $u->id)
            ),
        ]);
    }

    public function clearSavingGoal(Request $r)
    {
        $u = $r->user();
        if (! $u || $u->role !== 'kid') {
            return response()->json(['message' => __('app.award_redemption.kid_only')], 403);
        }

        AwardSavingGoal::query()
            ->where('family_id', $u->family_id)
            ->where('child_id', $u->id)
            ->delete();

        $this->forgetDashboardCaches((int) $u->family_id, (int) $u->id);

        return response()->json(['saving_goal' => null]);
    }

    /**
     * Vaiko išpirkimų sąrašas.
     */
    public function myRedemptions(Request $r)
    {
        $u = $r->user();
        if (! $u || $u->role !== 'kid') {
            abort(403);
        }

        $items = AwardRedemption::with('award')
            ->where('family_id', $u->family_id)
            ->where('child_id', $u->id)
            ->latest()
            ->get();

        return response()->json($items);
    }

    /**
     * Išpirkti apdovanojimą: nurašo Lemo, sukuria redemption,
     * apdovanojimą pažymi "panaudotu" (consumed_at) arba ištrina (fallback).
     */
    public function redeem(Request $r, Award $award)
    {
        $u = $r->user();
        if (! $u || $u->role !== 'kid') {
            return response()->json(['message' => __('app.award_redemption.kid_only')], 403);
        }
        if ($award->family_id !== $u->family_id) {
            return response()->json(['message' => __('app.award_redemption.wrong_family')], 403);
        }

        /** @var WalletService $wallet */
        $wallet = app(WalletService::class);

        $result = DB::transaction(function () use ($u, $award, $wallet) {
            $user = User::where('id', $u->id)->lockForUpdate()->firstOrFail();
            $awardRecord = Award::whereKey($award->id)->lockForUpdate()->first();

            if (! $awardRecord) {
                return response()->json(['message' => __('app.award_redemption.not_found')], 404);
            }

            if (
                (int) $awardRecord->family_id !== (int) $user->family_id
                || ! $awardRecord->isAvailableToChild((int) $user->id)
            ) {
                return response()->json(['message' => __('app.award_redemption.not_found')], 404);
            }

            $price = (int) ($awardRecord->price_lemo ?? 0);
            if ($price < 1) {
                return response()->json(['message' => __('app.award_redemption.invalid_price')], 422);
            }

            // neleisti išpirkti, jei jau panaudotas
            if (Schema::hasColumn('awards', 'consumed_at') && ! empty($awardRecord->consumed_at)) {
                return response()->json(['message' => __('app.award_redemption.already_consumed')], 422);
            }

            $balance = (int) $wallet->getBalance($user->id);
            if ($balance < $price) {
                return response()->json(['message' => __('app.award_redemption.insufficient_balance')], 422);
            }

            // nurašom balansą
            if (method_exists($wallet, 'debit')) {
                // debit(int $userId, int $amount, string $reason = null, ?int $byUserId = null)
                $wallet->debit($user->id, $price, 'award_redeem', $user->id);
            } elseif (method_exists($wallet, 'withdraw')) {
                $wallet->withdraw($user->id, $price, 'award_redeem', $user->id);
            } elseif (method_exists($wallet, 'addTransaction')) {
                $wallet->addTransaction($user->id, -$price, 'award_redeem', $user->id);
            } elseif (class_exists(LemoTransaction::class)) {
                LemoTransaction::create([
                    'user_id' => $user->id,
                    'amount' => -$price,
                    'reason' => 'award_redeem',
                    'meta' => json_encode([
                        'award_id' => $awardRecord->id,
                        'title' => $awardRecord->title,
                    ]),
                ]);
            } else {
                return response()->json(['message' => __('app.award_redemption.wallet_missing')], 500);
            }

            // sukurti redemption
            $redemption = AwardRedemption::create([
                'award_id' => $awardRecord->id,
                'child_id' => $user->id,
                'family_id' => $user->family_id,
                'status' => 'pending', // laukia tėvų peržiūros
                'award_title' => $awardRecord->title,
                'award_description' => $awardRecord->description,
                'award_price_lemo' => (int) ($awardRecord->price_lemo ?? 0),
                'award_image' => $awardRecord->image,
                'award_created_by' => $awardRecord->created_by,
                'award_infinity_award_id' => $awardRecord->infinity_award_id,
            ])->load('award');

            // Check if this is an infinity award
            $infinityAwardId = $awardRecord->infinity_award_id;

            // pažymim apdovanojimą panaudotu (ONE-TIME)
            if (Schema::hasColumn('awards', 'consumed_at')) {
                $awardRecord->consumed_at = Carbon::now();
                $awardRecord->save();
            } else {
                // jei nėra kolonos, tiesiog pašalinam įrašą, kad nebesimatytų
                $awardRecord->delete();
            }

            AwardSavingGoal::query()
                ->where('family_id', $user->family_id)
                ->where('child_id', $user->id)
                ->where('award_id', $awardRecord->id)
                ->delete();

            // If this is an infinity award, create a new instance
            if ($infinityAwardId) {
                $infinityAward = InfinityAward::find($infinityAwardId);
                if ($infinityAward && $infinityAward->is_active) {
                    $nextAward = Award::create([
                        'family_id' => $infinityAward->family_id,
                        'title' => $infinityAward->title,
                        'description' => $infinityAward->description,
                        'price_lemo' => $infinityAward->price_lemo,
                        'image' => $infinityAward->image,
                        'created_by' => $infinityAward->created_by,
                        'infinity_award_id' => $infinityAward->id,
                    ]);
                    $nextAward->recipients()->sync(
                        $awardRecord->recipients()->pluck('users.id')->all()
                    );

                    // Update last generated timestamp
                    $infinityAward->last_generated_at = Carbon::now();
                    $infinityAward->save();
                }
            }

            $newBalance = (int) $wallet->getBalance($user->id);

            return [
                'message' => __('app.award_redemption.ok'),
                'balance' => $newBalance,
                'redemption' => $redemption,
                'saving_goal' => null,
                'child' => $user,
                'award_title' => $redemption->award_title,
            ];
        });

        if ($result instanceof \Illuminate\Http\JsonResponse) {
            return $result;
        }

        // Check for achievement badges after successful redemption
        $newBadges = [];
        try {
            $achievementService = app(AchievementService::class);
            $newBadges = $achievementService->checkAwardsRedeemedBadges($u);
        } catch (\Throwable $e) {
            \Log::error('awards.badges.check.failed', [
                'err' => $e->getMessage(),
                'child_id' => $u->id,
            ]);
        }

        try {
            $parents = User::where('family_id', $u->family_id)
                ->where('role', 'parent')
                ->get();

            $pushService = app(FirebasePushService::class);
            $awardTitle = (string) ($result['award_title'] ?? __('mail.reward_redeemed.subject'));
            foreach ($parents as $parent) {
                $locale = $parent->last_locale ?? app()->getLocale();

                // Email notification: check specific notification type
                if ($parent->notificationEnabled('reward_redeemed')) {
                    $parent->notify(
                        new RewardRedeemedToParents($awardTitle, $u, $locale)
                    );
                }

                // Push notification: check push_enabled and push_reward_redeemed
                if ($parent->notificationEnabled('push_enabled') && $parent->notificationEnabled('push_reward_redeemed')) {
                    $pushService->sendRewardRedeemedToParent($parent, $result['redemption'], $u);
                }
            }
        } catch (\Throwable $e) {
            \Log::error('awards.notify.redeemed.failed', [
                'err' => $e->getMessage(),
                'award_id' => $award->id,
                'child_id' => $u->id,
            ]);
        }

        return response()->json([
            'message' => $result['message'],
            'balance' => $result['balance'],
            'redemption' => $result['redemption'],
            'saving_goal' => $result['saving_goal'] ?? null,
            'new_badges' => $newBadges,
        ]);
    }

    private function forgetDashboardCaches(int $familyId, int $childId): void
    {
        app(DashboardCache::class)->invalidate($familyId);
    }

    /*
    |--------------------------------------------------------------------------
    | PARENT pusė
    |--------------------------------------------------------------------------
    */

    /**
     * Visos šeimos išpirkimai tėvams (galima filtruoti fronte).
     */
    public function familyRedemptions(Request $r)
    {
        $u = $r->user();
        if (! $u || $u->role !== 'parent') {
            abort(403);
        }

        $items = AwardRedemption::with(['award', 'child'])
            ->where('family_id', $u->family_id)
            ->latest()
            ->get();

        return response()->json($items);
    }

    /**
     * Patvirtinti (pending -> approved).
     */
    public function approve(Request $r, AwardRedemption $redemption)
    {
        $u = $r->user();
        if (! $u || $u->role !== 'parent') {
            abort(403);
        }
        if ($redemption->family_id !== $u->family_id) {
            abort(403, __('app.award_redemption.not_your_family'));
        }

        if ($redemption->status !== 'pending') {
            return response()->json(['message' => __('app.award_redemption.not_pending_status')], 422);
        }

        $redemption->status = 'approved';
        $redemption->rejection_reason_code = null;
        $redemption->rejection_reason = null;
        $redemption->save();

        try {
            $child = $redemption->child;
            if ($child && $child->notificationEnabled('reward_approved')) {
                $locale = $child->last_locale ?? app()->getLocale();
                $child->notify(
                    new RewardApprovedToChild($redemption->award?->title ?? __('mail.reward_approved.subject'), $child, $locale)
                );
            }
        } catch (\Throwable $e) {
            \Log::error('awards.notify.approved.failed', [
                'err' => $e->getMessage(),
                'redemption_id' => $redemption->id,
            ]);
        }

        return response()->json([
            'id' => $redemption->id,
            'status' => $redemption->status,
        ]);
    }

    /**
     * Atmesti (→ rejected). Nedraudžiam atmesti approved? Paliekam tik pending → rejected,
     * jei norėsi, gali praplėsti logiką.
     */
    public function reject(Request $r, AwardRedemption $redemption)
    {
        $u = $r->user();
        if (! $u || $u->role !== 'parent') {
            abort(403);
        }
        if ($redemption->family_id !== $u->family_id) {
            abort(403, __('app.award_redemption.not_your_family'));
        }

        $data = $r->validate([
            'rejection_reason_code' => ['nullable', 'string', 'in:not_now,choose_another,talk_together,custom'],
            'rejection_reason' => ['nullable', 'string', 'max:280'],
        ]);
        $reasonCode = $data['rejection_reason_code'] ?? null;
        $reason = isset($data['rejection_reason'])
            ? trim((string) $data['rejection_reason'])
            : null;
        $reason = $reason !== '' ? $reason : null;

        $wallet = app(WalletService::class);

        $result = DB::transaction(function () use ($redemption, $u, $wallet, $reasonCode, $reason) {
            $locked = AwardRedemption::whereKey($redemption->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                return response()->json(['message' => __('app.award_redemption.reject_only_pending')], 422);
            }

            $locked->loadMissing('award');
            $refundAmount = (int) ($locked->award?->price_lemo ?? $locked->award_price_lemo ?? 0);

            if ($refundAmount > 0) {
                $wallet->credit($locked->child_id, $refundAmount, 'award_reject_refund', $u->id, [
                    'redemption_id' => $locked->id,
                    'award_id' => $locked->award_id,
                ]);
            } else {
                \Log::warning('awards.reject.missing_refund_amount', [
                    'redemption_id' => $locked->id,
                    'award_id' => $locked->award_id,
                    'child_id' => $locked->child_id,
                ]);
            }

            if (empty($locked->award_infinity_award_id)) {
                $award = $locked->award;
                if ($award) {
                    if (Schema::hasColumn('awards', 'consumed_at') && ! empty($award->consumed_at)) {
                        $award->consumed_at = null;
                        $award->save();
                    }
                } elseif (! empty($locked->award_title)) {
                    $award = Award::create([
                        'family_id' => $locked->family_id,
                        'title' => $locked->award_title,
                        'description' => $locked->award_description,
                        'price_lemo' => (int) ($locked->award_price_lemo ?? 0),
                        'image' => $locked->award_image,
                        'created_by' => $locked->award_created_by ?? $u->id,
                        'infinity_award_id' => $locked->award_infinity_award_id,
                    ]);

                    $locked->award_id = $award->id;
                } else {
                    \Log::warning('awards.reject.missing_award_snapshot', [
                        'redemption_id' => $locked->id,
                        'award_id' => $locked->award_id,
                        'child_id' => $locked->child_id,
                    ]);
                }
            }

            $locked->status = 'rejected';
            $locked->rejection_reason_code = $reasonCode;
            $locked->rejection_reason = $reason;
            $locked->save();

            return $locked;
        });

        if ($result instanceof \Illuminate\Http\JsonResponse) {
            return $result;
        }

        return response()->json([
            'id' => $result->id,
            'status' => $result->status,
            'rejection_reason_code' => $result->rejection_reason_code,
            'rejection_reason' => $result->rejection_reason,
        ]);
    }
}
