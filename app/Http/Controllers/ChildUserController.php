<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\ChildInvitationNotification;
use App\Services\FirebasePushService;
use App\Services\WalletService;
use App\Support\AvatarManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ChildUserController extends Controller
{
    /**
     * Vaikų sąrašas su saugiu Lemo balansu.
     */
    public function index(Request $request)
    {
        $parent = $request->user();
        abort_unless($parent && $parent->role === 'parent', 403);

        // Užtikriname, kad tėvas turi family_id
        if (empty($parent->family_id)) {
            $parent->family_id = $parent->id; // paprasta, be atskiros families lentelės
            $parent->save();
        }

        $q = User::query()
            ->from('users')
            ->where('users.family_id', $parent->family_id)
            ->where('users.role', 'kid')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.username', // kad galėtum rodyti username sąraše
                'users.avatar_path'
            );

        // 1) Jei turime ledgerio lentelę, sumuojam amount
        if (Schema::hasTable('wallet_transactions')) {
            $sub = DB::table('wallet_transactions')
                ->select('user_id', DB::raw('COALESCE(SUM(amount),0) as balance'))
                ->groupBy('user_id');

            $q->leftJoinSub($sub, 'wt', 'wt.user_id', '=', 'users.id')
                ->addSelect(DB::raw('COALESCE(wt.balance, 0) as balance'));
        } else {
            // 2) Fallback į galimus users.* stulpelius
            $picked = false;
            foreach (['balance_lemo', 'lemo_balance', 'lemo'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $q->addSelect(DB::raw("COALESCE(users.$col, 0) as balance"));
                    $picked = true;
                    break;
                }
            }
            if (! $picked) {
                $q->addSelect(DB::raw('0 as balance'));
            }
        }

        $kids = $q->orderBy('users.name')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'email' => $row->email,
                'username' => $row->username,
                'avatar_url' => AvatarManager::url($row->avatar_path ?? null),
                'balance' => (int) ($row->balance ?? 0),
            ])
            ->values();

        // Inertia: render vaizdą
        if (! $request->wantsJson()) {
            return inertia('Children/Index', [
                'kids' => $kids,
            ]);
        }

        // axios: grąžinam JSON
        return response()->json([
            'kids' => $kids,
        ]);
    }

    /**
     * Naujo vaiko sukūrimas (be privalomo el. pašto).
     * Vaikas gali turėti email, username arba abu, bet bent vienas privalomas.
     * Visada pririšamas prie tėvo šeimos.
     */
    public function store(Request $request)
    {
        $parent = $request->user();
        abort_unless($parent && $parent->role === 'parent', 403);

        // Užtikriname tėvui family_id (jei dar nebuvo)
        if (empty($parent->family_id)) {
            $parent->family_id = $parent->id;
            $parent->save();
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // email: neprivalomas, bet jei nurodytas, turi būti validus ir unikalus
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            // username: neprivalomas, bet jei nurodytas, turi būti unikalus, be tarpų
            'username' => ['nullable', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            // Optional: lets a parent give a username-only kid a password right away.
            'password' => ['nullable', 'string', 'min:6', 'max:255'],
        ]);

        // Verslo taisyklė: bent vienas iš [email, username] privalomas
        if (empty($data['email']) && empty($data['username'])) {
            $msg = __('family.validation.email_or_username_required');

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $msg,
                    'errors' => [
                        'email' => [$msg],
                        'username' => [$msg],
                    ],
                ], 422);
            }

            return back()
                ->withErrors([
                    'email' => $msg,
                    'username' => $msg,
                ])
                ->withInput();
        }

        // random password tik tam, kad DB nebūtų null; vaikui jis bus pakeistas
        $randomPassword = Str::random(32);

        $user = new User;
        $user->name = $data['name'];
        $user->email = ! empty($data['email']) ? strtolower($data['email']) : null;
        $user->username = ! empty($data['username']) ? $data['username'] : null;
        $user->role = 'kid';
        $user->family_id = $parent->family_id;
        $user->password = Hash::make($data['password'] ?? $randomPassword);
        $user->save();

        // Jei nurodytas el. paštas, siunčiam tokį pat kvietimą kaip registracijos metu
        if ($user->email && $user->notificationEnabled('family_member_added')) {
            $locale = $request->input('locale', app()->getLocale());

            $token = Password::broker()->createToken($user);

            $user->notify(
                (new ChildInvitationNotification($token))
                    ->locale($locale)
            );
        }

        if ($request->wantsJson()) {
            $kids = $this->kidsForParentFamily($parent->family_id);

            return response()->json([
                'message' => __('family.flash.child_created_with_invite'),
                'kids' => $kids,
            ]);
        }

        return back()->with('success', __('family.flash.child_created_with_invite'));
    }

    /**
     * Redagavimas (slaptažodis neprivalomas).
     * Vaikas PRIVALO priklausyti tai pačiai šeimai.
     */
    public function update(Request $request, User $child)
    {
        $parent = $request->user();
        abort_unless($parent && $parent->role === 'parent', 403);

        // Užtikriname tėvo family_id
        if (empty($parent->family_id)) {
            $parent->family_id = $parent->id;
            $parent->save();
        }

        if ($child->role !== 'kid' || (int) $child->family_id !== (int) $parent->family_id) {
            $msg = __('family.error.cannot_edit_child');

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $msg,
                ], 403);
            }

            return back()->with('error', $msg);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'nullable', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($child->id),
            ],
            'username' => [
                'nullable', 'string', 'max:50', 'alpha_dash',
                Rule::unique('users', 'username')->ignore($child->id),
            ],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        // verslo taisyklė: bent vienas iš [email, username] privalomas
        if (empty($data['email']) && empty($data['username'])) {
            $msg = __('family.validation.email_or_username_required');

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $msg,
                    'errors' => [
                        'email' => [$msg],
                        'username' => [$msg],
                    ],
                ], 422);
            }

            return back()
                ->withErrors([
                    'email' => $msg,
                    'username' => $msg,
                ])
                ->withInput();
        }

        $child->name = $data['name'];
        $child->email = ! empty($data['email']) ? strtolower($data['email']) : null;
        $child->username = ! empty($data['username']) ? $data['username'] : null;
        $child->family_id = $parent->family_id; // sutvirtinam priklausomybę

        if (! empty($data['password'])) {
            $child->password = Hash::make($data['password']);
        }

        $child->save();

        if ($request->wantsJson()) {
            $kids = $this->kidsForParentFamily($parent->family_id);

            return response()->json([
                'message' => __('family.flash.child_updated'),
                'kids' => $kids,
            ]);
        }

        return back()->with('success', __('family.flash.child_updated'));
    }

    /**
     * Ištrynimas (tik tos pačios šeimos vaikas).
     */
    public function destroy(Request $request, User $child)
    {
        $parent = $request->user();
        abort_unless($parent && $parent->role === 'parent', 403);

        // Užtikriname tėvo family_id
        if (empty($parent->family_id)) {
            $parent->family_id = $parent->id;
            $parent->save();
        }

        if ($child->role !== 'kid' || (int) $child->family_id !== (int) $parent->family_id) {
            $msg = __('family.error.cannot_delete_child');

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $msg,
                ], 403);
            }

            return back()->with('error', $msg);
        }

        $child->delete();

        if ($request->wantsJson()) {
            $kids = $this->kidsForParentFamily($parent->family_id);

            return response()->json([
                'message' => __('family.flash.child_deleted'),
                'kids' => $kids,
            ]);
        }

        return back()->with('success', __('family.flash.child_deleted'));
    }

    /**
     * Pagalbinis: grąžina vaikų sąrašą su balansu, kaip index().
     */
    protected function kidsForParentFamily(int $familyId)
    {
        $q = User::query()
            ->from('users')
            ->where('users.family_id', $familyId)
            ->where('users.role', 'kid')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.username',
                'users.avatar_path'
            );

        if (Schema::hasTable('wallet_transactions')) {
            $sub = DB::table('wallet_transactions')
                ->select('user_id', DB::raw('COALESCE(SUM(amount),0) as balance'))
                ->groupBy('user_id');

            $q->leftJoinSub($sub, 'wt', 'wt.user_id', '=', 'users.id')
                ->addSelect(DB::raw('COALESCE(wt.balance, 0) as balance'));
        } else {
            $picked = false;
            foreach (['balance_lemo', 'lemo_balance', 'lemo'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $q->addSelect(DB::raw("COALESCE(users.$col, 0) as balance"));
                    $picked = true;
                    break;
                }
            }
            if (! $picked) {
                $q->addSelect(DB::raw('0 as balance'));
            }
        }

        return $q->orderBy('users.name')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'email' => $row->email,
                'username' => $row->username,
                'avatar_url' => AvatarManager::url($row->avatar_path ?? null),
                'balance' => (int) ($row->balance ?? 0),
            ])
            ->values();
    }

    /**
     * Give Lemo to a child (parent gift).
     */
    public function giveLemo(Request $request, User $child)
    {
        $parent = $request->user();
        abort_unless($parent && $parent->role === 'parent', 403);

        // Ensure parent has family_id
        if (empty($parent->family_id)) {
            $parent->family_id = $parent->id;
            $parent->save();
        }

        // Verify child belongs to same family
        if ($child->role !== 'kid' || (int) $child->family_id !== (int) $parent->family_id) {
            $msg = __('family.error.cannot_give_lemo');

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $msg,
                ], 403);
            }

            return back()->with('error', $msg);
        }

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:10000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = ($data['reason'] ?? null) ?: __('family.lemo_gift_default_reason');
        if ($reason === 'family.lemo_gift_default_reason') {
            $reason = 'Gift from parent';
        }

        // Create wallet transaction
        app(WalletService::class)->credit(
            $child->id,
            $data['amount'],
            $reason,
            $parent->id,
            [
                'type' => 'lemo_gift',
            ]
        );

        // Send push notification to kid
        if ($child->notificationEnabled('push_enabled')) {
            try {
                app(FirebasePushService::class)->sendLemoGiftToKid(
                    $child,
                    $parent,
                    $data['amount'],
                    $data['reason'] ?? null // Use original reason (not default) for notification
                );
            } catch (\Throwable $e) {
                // Log but don't fail the request
                \Log::warning('Failed to send Lemo gift push notification', [
                    'child_id' => $child->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($request->wantsJson()) {
            $kids = $this->kidsForParentFamily($parent->family_id);

            return response()->json([
                'message' => __('family.flash.lemo_given', ['amount' => $data['amount'], 'name' => $child->name]),
                'kids' => $kids,
            ]);
        }

        return back()->with('success', __('family.flash.lemo_given', ['amount' => $data['amount'], 'name' => $child->name]));
    }

    /**
     * Debit Lemo from a child (parent manual adjustment).
     */
    public function takeLemo(Request $request, User $child)
    {
        $parent = $request->user();
        abort_unless($parent && $parent->role === 'parent', 403);

        if (empty($parent->family_id)) {
            $parent->family_id = $parent->id;
            $parent->save();
        }

        if ($child->role !== 'kid' || (int) $child->family_id !== (int) $parent->family_id) {
            $msg = __('family.error.cannot_take_lemo');

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $msg,
                ], 403);
            }

            return back()->with('error', $msg);
        }

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:10000'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $wallet = app(WalletService::class);
        $balance = (int) $wallet->getBalance($child->id);

        if ($balance < (int) $data['amount']) {
            $msg = __('family.error.not_enough_lemo');

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $msg,
                ], 422);
            }

            return back()->with('error', $msg);
        }

        $reason = ($data['reason'] ?? null) ?: __('family.lemo_debit_default_reason');
        if ($reason === 'family.lemo_debit_default_reason') {
            $reason = 'Manual parent deduction';
        }

        $wallet->debit(
            $child->id,
            (int) $data['amount'],
            $reason,
            $parent->id,
            [
                'type' => 'lemo_manual_debit',
            ]
        );

        if ($request->wantsJson()) {
            $kids = $this->kidsForParentFamily($parent->family_id);

            return response()->json([
                'message' => __('family.flash.lemo_taken', ['amount' => $data['amount'], 'name' => $child->name]),
                'kids' => $kids,
            ]);
        }

        return back()->with('success', __('family.flash.lemo_taken', ['amount' => $data['amount'], 'name' => $child->name]));
    }
}
