<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AwardRedemption;
use Illuminate\Http\Request;

class RedemptionsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && in_array($user->role, ['parent', 'kid'], true), 403);

        $query = AwardRedemption::with(['award', 'child'])->orderByDesc('id');

        if ($user->role === 'parent') {
            $query->where('family_id', $user->family_id);
        } else {
            $query->where('child_id', $user->id);
        }

        $paginator = $query->paginate(20);
        $paginator->setCollection(
            $paginator->getCollection()->map(fn (AwardRedemption $redemption) => $this->transform($redemption))
        );

        return $paginator;
    }

    public function show(Request $request, AwardRedemption $redemption)
    {
        abort_unless($this->canView($request->user(), $redemption), 403);

        return $this->transform($redemption->load(['award', 'child']));
    }

    public function approve(Request $request, AwardRedemption $redemption)
    {
        return app(AwardRedemptionsController::class)->approve($request, $redemption);
    }

    private function canView($user, AwardRedemption $redemption): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->role === 'parent') {
            return (int) $user->family_id === (int) $redemption->family_id;
        }

        if ($user->role === 'kid') {
            return (int) $user->id === (int) $redemption->child_id;
        }

        return false;
    }

    private function transform(AwardRedemption $redemption): array
    {
        $rewardTitle = $redemption->award?->title ?? $redemption->award_title;
        $rewardDescription = $redemption->award?->description ?? $redemption->award_description;
        $rewardPrice = (int) ($redemption->award?->price_lemo ?? $redemption->award_price_lemo ?? 0);

        return [
            'id' => $redemption->id,
            'reward_id' => $redemption->award_id,
            'child_id' => $redemption->child_id,
            'user_id' => $redemption->child_id,
            'family_id' => $redemption->family_id,
            'status' => $redemption->status,
            'approved_by' => $redemption->approved_by,
            'approved_at' => optional($redemption->approved_at)->toIso8601String(),
            'created_at' => optional($redemption->created_at)->toIso8601String(),
            'updated_at' => optional($redemption->updated_at)->toIso8601String(),
            'reward' => [
                'id' => $redemption->award_id,
                'title' => $rewardTitle,
                'description' => $rewardDescription,
                'price' => $rewardPrice,
                'price_lemo' => $rewardPrice,
            ],
            'child' => $redemption->child ? [
                'id' => $redemption->child->id,
                'name' => $redemption->child->name,
            ] : null,
        ];
    }
}
