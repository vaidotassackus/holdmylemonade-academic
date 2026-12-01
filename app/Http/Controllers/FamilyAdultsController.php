<?php

namespace App\Http\Controllers;

use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\AdultInvitationNotification;
use App\Services\WeeklyGoalRankingService;
use App\Support\AvatarManager;
use App\Support\AwardSavingGoalPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class FamilyAdultsController extends Controller
{
    /**
     * Pagalbinis: grąžina šeimos suaugusiųjų sąrašą.
     */
    protected function getAdultsForFamily(int $familyId)
    {
        return User::query()
            ->from('users')
            ->leftJoin('family_members as fm', function ($join) use ($familyId) {
                $join->on('fm.user_id', '=', 'users.id')
                    ->where('fm.family_id', '=', $familyId);
            })
            ->where('users.family_id', $familyId)
            ->where('users.role', 'parent')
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
     * Pagalbinis: grąžina šeimos vaikų sąrašą su balansu.
     */
    protected function getKidsForFamily(int $familyId)
    {
        $kidsQ = User::query()
            ->from('users')
            ->where('users.family_id', $familyId)
            ->where('users.role', 'kid')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.username',   // <-- ČIA PRIDĖJOM USERNAME
                'users.avatar_path'
            );

        if (Schema::hasTable('wallet_transactions')) {
            $sub = DB::table('wallet_transactions')
                ->select('user_id', DB::raw('COALESCE(SUM(amount),0) as balance'))
                ->groupBy('user_id');

            $kidsQ->leftJoinSub($sub, 'wt', 'wt.user_id', '=', 'users.id')
                ->addSelect(DB::raw('COALESCE(wt.balance, 0) as balance'));
        } else {
            $kidsQ->addSelect(DB::raw('0 as balance'));
        }

        $kids = $kidsQ
            ->orderBy('users.name')
            ->get();

        $rankingsByKidId = app(WeeklyGoalRankingService::class)
            ->currentForKidIds($kids->pluck('id'));

        $kids = $kids
            ->map(function ($row) use ($rankingsByKidId) {
                return [
                    'id' => $row->id,
                    'name' => $row->name,
                    'email' => $row->email,
                    'username' => $row->username,            // <-- GRĄŽINAM
                    'avatar_url' => AvatarManager::url($row->avatar_path ?? null),
                    'balance' => (int) ($row->balance ?? 0),
                    'global_weekly_rank' => $rankingsByKidId[(int) $row->id] ?? null,
                ];
            });

        return AwardSavingGoalPresenter::attachToKidRows($familyId, $kids);
    }

    /**
     * Suaugusiųjų sąrašas šeimoje (tik parent)
     */
    public function index(Request $request)
    {
        $u = $request->user();
        $fid = (int) $u->family_id;

        $adults = $this->getAdultsForFamily($fid);
        $canManage = $this->isPrimaryAdult($fid, (int) $u->id);

        if ($request->wantsJson()) {
            return response()->json([
                'adults' => $adults,
                'canManage' => $canManage,
                'familyId' => $fid,
            ]);
        }

        return Inertia::render('Family/AdultsIndex', [
            'adults' => $adults,
            'familyId' => $fid,
            'canManage' => $canManage,
        ]);
    }

    /**
     * Tikrina ar prisijungęs vartotojas yra šeimos primary suaugęs.
     */
    protected function isPrimaryAdult(int $familyId, int $userId): bool
    {
        return FamilyMember::where('family_id', $familyId)
            ->where('user_id', $userId)
            ->where('is_primary', true)
            ->exists();
    }

    /**
     * Sukuria / pakviečia naują suaugusį (tik primary).
     */
    public function store(Request $request)
    {
        $me = $request->user();
        $fid = (int) $me->family_id;

        abort_unless($this->isPrimaryAdult($fid, (int) $me->id), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role_in_family' => ['required', Rule::in(FamilyMember::ROLES)],
            'locale' => ['nullable', 'string', 'max:5'],
        ]);

        // Atsitiktinis slaptažodis DB, kad nebūtų tuščia reikšmė
        $randomPassword = Str::random(32);

        $adult = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'role' => 'parent',
            'family_id' => $fid,
            'password' => Hash::make($randomPassword),
        ]);

        FamilyMember::create([
            'family_id' => $fid,
            'user_id' => $adult->id,
            'role_in_family' => $data['role_in_family'],
            'is_primary' => false,
        ]);

        // lokalė: iš formos, jei nėra, iš app
        $locale = $data['locale'] ?? $request->input('locale', app()->getLocale());

        // Password reset token (naudojam kaip „Set your password“)
        $token = Password::broker()->createToken($adult);

        // Bandom siųsti laišką, bet jei kas, nelaužom viso request'o
        try {
            Log::info('ADULT INVITE: about to send', [
                'adult_id' => $adult->id,
                'email' => $adult->email,
                'locale' => $locale,
            ]);

            if ($adult->notificationEnabled('family_member_added')) {
                $adult->notifyNow(
                    (new AdultInvitationNotification($token))
                        ->locale($locale)
                );
            }

            Log::info('ADULT INVITE: notification sent', [
                'adult_id' => $adult->id,
                'email' => $adult->email,
            ]);
        } catch (\Throwable $e) {
            Log::error('ADULT INVITE: failed to send', [
                'adult_id' => $adult->id,
                'email' => $adult->email,
                'error' => $e->getMessage(),
            ]);
            // Čia sąmoningai NEmetam exception, kad API neatiduotų 500
        }

        $message = __('family.backend.invited');

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'adults' => $this->getAdultsForFamily($fid),
                'kids' => $this->getKidsForFamily($fid),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Atnaujina suaugusį (tik primary)
     */
    public function update(Request $request, User $user)
    {
        $me = $request->user();
        $fid = (int) $me->family_id;

        abort_unless($this->isPrimaryAdult($fid, (int) $me->id), 403);
        abort_unless($user->role === 'parent' && (int) $user->family_id === $fid, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role_in_family' => ['required', Rule::in(FamilyMember::ROLES)],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $user->update([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
        ]);

        $fm = FamilyMember::firstOrCreate(
            ['family_id' => $fid, 'user_id' => $user->id],
            ['role_in_family' => $data['role_in_family'], 'is_primary' => false]
        );

        $fm->role_in_family = $data['role_in_family'];

        if (array_key_exists('is_primary', $data)) {
            if ($data['is_primary']) {
                $fm->is_primary = true;
            } else {
                $otherPrimaryExists = FamilyMember::where('family_id', $fid)
                    ->where('is_primary', true)
                    ->where('user_id', '!=', $user->id)
                    ->exists();

                if (! $otherPrimaryExists) {
                    $msg = __('family.backend.must_have_admin');

                    if ($request->wantsJson()) {
                        return response()->json(['message' => $msg], 422);
                    }

                    return back()->with('error', $msg);
                }
                $fm->is_primary = false;
            }
        }

        $fm->save();

        $message = __('family.backend.updated');

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'adults' => $this->getAdultsForFamily($fid),
                'kids' => $this->getKidsForFamily($fid),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Ištrina suaugusį (tik primary; ne save; ne paskutinį primary)
     */
    public function destroy(Request $request, User $user)
    {
        $me = $request->user();
        $fid = (int) $me->family_id;

        abort_unless($this->isPrimaryAdult($fid, (int) $me->id), 403);
        abort_unless($user->role === 'parent' && (int) $user->family_id === $fid, 403);

        if ($user->id === $me->id) {
            $msg = __('family.backend.cannot_delete_self');

            if ($request->wantsJson()) {
                return response()->json(['message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        $fm = FamilyMember::where('family_id', $fid)->where('user_id', $user->id)->first();

        if ($fm && $fm->is_primary) {
            $otherPrimaryExists = FamilyMember::where('family_id', $fid)
                ->where('is_primary', true)
                ->where('user_id', '!=', $user->id)
                ->exists();

            if (! $otherPrimaryExists) {
                $msg = __('family.backend.cannot_delete_last_admin');

                if ($request->wantsJson()) {
                    return response()->json(['message' => $msg], 422);
                }

                return back()->with('error', $msg);
            }
        }

        DB::transaction(function () use ($fm, $me, $user) {
            $this->reassignAdultReferences((int) $user->id, (int) $me->id);

            if ($fm) {
                $fm->delete();
            }

            $user->delete();
        });

        $message = __('family.backend.deleted');

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'adults' => $this->getAdultsForFamily($fid),
                'kids' => $this->getKidsForFamily($fid),
            ]);
        }

        return back()->with('success', $message);
    }

    protected function reassignAdultReferences(int $fromUserId, int $toUserId): void
    {
        $updates = [
            ['table' => 'goals', 'column' => 'created_by', 'value' => $toUserId],
            ['table' => 'goals', 'column' => 'approved_by', 'value' => null],
            ['table' => 'goal_templates', 'column' => 'created_by', 'value' => $toUserId],
            ['table' => 'awards', 'column' => 'created_by', 'value' => $toUserId],
            ['table' => 'infinity_awards', 'column' => 'created_by', 'value' => $toUserId],
            ['table' => 'scheduled_goals', 'column' => 'user_id', 'value' => $toUserId],
            ['table' => 'award_redemptions', 'column' => 'approved_by', 'value' => null],
            ['table' => 'submissions', 'column' => 'approved_by', 'value' => null],
            ['table' => 'wallet_transactions', 'column' => 'created_by', 'value' => null],
        ];

        foreach ($updates as $update) {
            $table = $update['table'];
            $column = $update['column'];
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->where($column, $fromUserId)
                ->update([$column => $update['value']]);
        }
    }

    /**
     * JSON santrauka: suaugusieji + vaikai (su balansu).
     * Veikia tiek tėvams, tiek vaikams.
     */
    public function summary(Request $request)
    {
        $u = $request->user();
        $fid = (int) $u->family_id;

        return response()->json([
            'adults' => $this->getAdultsForFamily($fid),
            'kids' => $this->getKidsForFamily($fid),
        ]);
    }
}
