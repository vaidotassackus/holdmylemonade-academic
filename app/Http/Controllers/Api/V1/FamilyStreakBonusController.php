<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Services\StreakBonusSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The family's streak bonus rule for the native app. The web saves it from
 * its settings page (SettingsController::updateStreakBonus); both go through
 * StreakBonusSettings. Only the primary adult of a Premium family may change
 * it, which the web enforces partly in its page.
 */
class FamilyStreakBonusController extends Controller
{
    public function __invoke(Request $request, StreakBonusSettings $settings): JsonResponse
    {
        $user = $request->user();
        $family = Family::query()->find($user->family_id);
        abort_unless($family, 404);

        $isPrimary = FamilyMember::query()
            ->where('user_id', $user->id)
            ->where('family_id', $family->id)
            ->where('is_primary', true)
            ->exists();
        abort_unless($isPrimary, 403, __('app.streak_bonus.primary_only'));
        abort_unless($family->hasActivePremium(), 403, __('app.streak_bonus.premium_only'));

        $rule = $request->validate([
            'enabled' => ['required', 'boolean'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'integer', 'min:1'],
        ]);

        if ($rule['type'] === 'percent' && (int) $rule['value'] > 100) {
            throw ValidationException::withMessages([
                'value' => __('app.streak_bonus.percent_max'),
            ]);
        }

        $settings->update($user, $family, [
            'enabled' => (bool) $rule['enabled'],
            'type' => $rule['type'],
            'value' => (int) $rule['value'],
        ]);

        $family->refresh();

        // The same shape as `family.streak_bonus` in GET /me.
        return response()->json([
            'streak_bonus' => [
                'enabled' => (bool) $family->streak_bonus_enabled,
                'type' => $family->streak_bonus_type ?? 'percent',
                'value' => (int) ($family->streak_bonus_value ?? 10),
                'milestone' => (int) ($family->streak_bonus_milestone ?? 7),
            ],
        ]);
    }
}
