<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AvatarManager;
use App\Support\AwardSavingGoalPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class FamilyController extends Controller
{
    public function updateMemberPhoto(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($actor && $actor->role === 'parent', 403);

        if (empty($actor->family_id)) {
            $actor->family_id = $actor->id;
            $actor->save();
        }

        $familyId = (int) $actor->family_id;
        abort_unless($familyId > 0 && (int) $user->family_id === $familyId, 403);

        // Adult photos can be managed only by primary parent.
        if ($user->role === 'parent' && ! $this->isPrimaryAdult($familyId, (int) $actor->id)) {
            abort(403);
        }

        $validated = $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:20480'],
        ]);

        $oldPath = $user->avatar_path;
        $newPath = AvatarManager::store($validated['photo']);
        $user->forceFill(['avatar_path' => $newPath])->save();
        AvatarManager::delete($oldPath);

        return response()->json([
            'id' => $user->id,
            'avatar_url' => AvatarManager::url($newPath),
        ]);
    }

    public function destroyMemberPhoto(Request $request, User $user)
    {
        $actor = $request->user();
        abort_unless($actor && $actor->role === 'parent', 403);

        if (empty($actor->family_id)) {
            $actor->family_id = $actor->id;
            $actor->save();
        }

        $familyId = (int) $actor->family_id;
        abort_unless($familyId > 0 && (int) $user->family_id === $familyId, 403);

        if ($user->role === 'parent' && ! $this->isPrimaryAdult($familyId, (int) $actor->id)) {
            abort(403);
        }

        $oldPath = $user->avatar_path;
        $user->forceFill(['avatar_path' => null])->save();
        AvatarManager::delete($oldPath);

        return response()->json([
            'id' => $user->id,
            'avatar_url' => null,
        ]);
    }

    /**
     * Inertia puslapis „Šeima“: vaikai + suaugę.
     */
    public function index(Request $request): Response
    {
        $u = $request->user();
        abort_unless($u, 403);

        // Užtikrinam family_id
        if (empty($u->family_id)) {
            $u->family_id = $u->id;
            $u->save();
        }

        $fid = (int) $u->family_id;
        $adults = $this->buildAdults($fid);
        $kids = $this->buildKids($fid);

        return Inertia::render('Family/Index', [
            'adults' => $adults->values(), // masyvai, ne modeliai
            'kids' => $kids->values(),
            'canManage' => method_exists($u, 'isPrimaryAdult')
                ? (bool) $u->isPrimaryAdult()
                : false,
        ]);
    }

    /**
     * JSON santrauka dashboard’ui.
     * GET /family/summary
     */
    public function summary(Request $request)
    {
        $u = $request->user();
        abort_unless($u, 403);

        if (empty($u->family_id)) {
            $u->family_id = $u->id;
            $u->save();
        }

        $fid = (int) $u->family_id;
        $adults = $this->buildAdults($fid);
        $kids = $this->buildKids($fid);

        return response()->json([
            'adults' => $adults->values(), // čia irgi gryni masyvai
            'kids' => $kids->values(),
        ]);
    }

    /* =========================================================
     * Helperiai
     * =======================================================*/

    /**
     * Suaugusieji šeimoje.
     */
    protected function buildAdults(int $fid)
    {
        return User::query()
            ->from('users')
            ->leftJoin('family_members as fm', function ($join) use ($fid) {
                $join->on('fm.user_id', '=', 'users.id')
                    ->where('fm.family_id', '=', $fid);
            })
            ->where('users.family_id', $fid)
            ->whereIn('users.role', ['parent', 'adult'])
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.avatar_path',
                DB::raw("COALESCE(fm.role_in_family, 'other') as role_in_family"),
                DB::raw('COALESCE(fm.is_primary, 0) as is_primary'),
            ])
            ->orderByDesc('fm.is_primary')
            ->orderBy('users.name')
            ->get()
            ->map(function ($row) {
                // Grąžinam paprastą masyvą, jokių $hidden iš User modelio
                return [
                    'id' => $row->id,
                    'name' => $row->name,
                    'email' => $row->email,
                    'avatar_url' => AvatarManager::url($row->avatar_path ?? null),
                    'role_in_family' => $row->role_in_family,
                    'is_primary' => (bool) $row->is_primary,
                ];
            });
    }

    /**
     * Vaikai šeimoje + saugus balansas.
     */
    protected function buildKids(int $fid)
    {
        $kidsQ = User::query()
            ->from('users')
            ->where('users.family_id', $fid)
            ->where('users.role', 'kid')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.username',
                'users.avatar_path'
            );

        // Balansas iš wallet_transactions (jei yra)
        if (Schema::hasTable('wallet_transactions')) {
            $sub = DB::table('wallet_transactions')
                ->select('user_id', DB::raw('COALESCE(SUM(amount), 0) as balance'))
                ->groupBy('user_id');

            $kidsQ->leftJoinSub($sub, 'wt', 'wt.user_id', '=', 'users.id')
                ->addSelect(DB::raw('COALESCE(wt.balance, 0) as balance'));
        } else {
            // Fallback: bandome rasti balance stulpelį users lentelėje
            $picked = false;
            foreach (['balance_lemo', 'lemo_balance', 'lemo'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $kidsQ->addSelect(DB::raw("COALESCE(users.$col, 0) as balance"));
                    $picked = true;
                    break;
                }
            }

            if (! $picked) {
                $kidsQ->addSelect(DB::raw('0 as balance'));
            }
        }

        $kids = $kidsQ
            ->orderBy('users.name')
            ->get()
            ->map(function ($row) {
                return [
                    'id' => $row->id,
                    'name' => $row->name,
                    'email' => $row->email,
                    'username' => $row->username,               // <- čia garantuotai keliauja
                    'avatar_url' => AvatarManager::url($row->avatar_path ?? null),
                    'balance' => (int) ($row->balance ?? 0),
                ];
            });

        return AwardSavingGoalPresenter::attachToKidRows($fid, $kids);
    }

    protected function isPrimaryAdult(int $familyId, int $userId): bool
    {
        return \App\Models\FamilyMember::where('family_id', $familyId)
            ->where('user_id', $userId)
            ->where('is_primary', true)
            ->exists();
    }
}
