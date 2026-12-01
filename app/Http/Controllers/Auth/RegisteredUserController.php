<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\ChildInvitationNotification;
use App\Notifications\NewFamilyRegistered;
use App\Services\FamilyCampaignAttributionRecorder;
use App\Services\ReferralRewardService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly ReferralRewardService $referrals,
        private readonly FamilyCampaignAttributionRecorder $campaignAttribution,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function store(Request $request): RedirectResponse
    {
        // 1) Bazinė tėvo/mamos validacija (BE Rule::unique)
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
            ],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'role_in_family' => ['required', Rule::in(FamilyMember::ROLES)],
            'referral_code' => ['nullable', 'string', 'max:24'],

            // Vaikas inline (pasirinktinai)
            'add_child_now' => ['nullable', 'boolean'],
            'child_name' => ['nullable', 'string', 'max:255'],
            'child_email' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'child_username' => ['nullable', 'string', 'max:255'],
        ], [
            'role_in_family.required' => __('validation.roleInFamilyRequired'),
        ]);

        $addChildNow = (bool) ($validated['add_child_now'] ?? false);
        $parentEmail = strtolower($validated['email']);
        $childEmail = strtolower((string) ($validated['child_email'] ?? ''));
        $childUsername = strtolower((string) ($validated['child_username'] ?? ''));
        $referralCodeInput = strtoupper(trim((string) ($validated['referral_code'] ?? '')));

        // 1.1) Rankinis unikalumo check tėvui
        if (User::where('email', $parentEmail)->exists()) {
            throw ValidationException::withMessages([
                'email' => [__('auth.emailAlreadyRegistered')],
            ]);
        }

        // 2) Jei pažymėta "pridėti vaiką", priverstinė vaiko validacija (email OR username)
        if ($addChildNow === true) {
            // 2.0) Vaiko vardas: privalomas
            $request->validate([
                'child_name' => ['required', 'string', 'max:255'],
            ], [
                'child_name.required' => __('validation.childNameRequiredWhenAdd'),
            ]);

            // 2.1) Bent vienas iš email / username turi būti užpildytas
            if ($childEmail === '' && $childUsername === '') {
                throw ValidationException::withMessages([
                    'child_email' => [__('family.validation.email_or_username_required')],
                    'child_username' => [__('family.validation.email_or_username_required')],
                ]);
            }

            // 2.2) Vaiko email negali sutapti su tėvo/globėjo
            if ($childEmail !== '' && $childEmail === $parentEmail) {
                throw ValidationException::withMessages([
                    'child_email' => [__('validation.childEmailSameAsParent')],
                ]);
            }

            // 2.3) Rankinis unikalumo check vaikui: email
            if ($childEmail !== '' && User::where('email', $childEmail)->exists()) {
                throw ValidationException::withMessages([
                    'child_email' => [__('validation.childEmailUnique')],
                ]);
            }

            // 2.4) Rankinis unikalumo check vaikui: username
            if ($childUsername !== '' && User::where('username', $childUsername)->exists()) {
                throw ValidationException::withMessages([
                    'child_username' => [__('validation.childUsernameUnique')],
                ]);
            }
        }

        // 3) Transaction: sukuriam tėvą, šeimą, (pasirinktinai) vaiką
        try {
            $user = DB::transaction(function () use (
                $validated,
                $request,
                $parentEmail,
                $childEmail,
                $childUsername,
                $addChildNow,
                $referralCodeInput
            ) {
                // 3.1) Sukuriam tėvą/mamą
                /** @var \App\Models\User $u */
                $u = User::create([
                    'name' => $validated['name'],
                    'email' => $parentEmail,
                    'password' => Hash::make($validated['password']),
                    'role' => 'parent', // suderinta su app logika
                ]);

                // 3.2) families eilutė su id = user.id (tavo pattern)
                $newFamilyReferralCode = $this->generateReferralCode();
                DB::table('families')->updateOrInsert(
                    ['id' => $u->id],
                    [
                        'name' => $u->name.' family',
                        'referral_code' => $newFamilyReferralCode,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );

                // 3.3) Pririšam user prie šeimos
                if (empty($u->family_id)) {
                    $u->family_id = $u->id;
                    $u->save();
                }

                $this->campaignAttribution->recordRegistration($u->family_id, $request);

                // 3.4) FamilyMember įrašas tėvui/mamai
                FamilyMember::updateOrCreate(
                    ['family_id' => $u->family_id, 'user_id' => $u->id],
                    [
                        'role_in_family' => $validated['role_in_family'],
                        'is_primary' => true,
                    ]
                );

                // 3.5) Pasirinktinai kuriam vaiką
                if ($addChildNow === true) {
                    $randomPassword = Str::random(32); // kad nebūtų null DB

                    /** @var \App\Models\User $kid */
                    $kid = User::create([
                        'name' => $request->string('child_name'),
                        'email' => $childEmail ?: null,
                        'username' => $childUsername ?: null,
                        'password' => Hash::make($randomPassword),
                        'role' => 'kid',
                        'family_id' => $u->family_id,
                    ]);

                    // Kvietimo laišką siunčiam tik tada, kai yra vaiko el. paštas
                    if (! empty($childEmail) && $kid->notificationEnabled('family_member_added')) {
                        $locale = $request->input('locale', app()->getLocale());
                        $token = Password::broker()->createToken($kid);

                        $kid->notify(
                            (new ChildInvitationNotification($token))
                                ->locale($locale)
                        );
                    }

                    // Jei ateityje norėsi FamilyMember vaikams, vieta čia
                    // FamilyMember::updateOrCreate([...]);
                }

                if ($referralCodeInput !== '') {
                    $family = Family::find($u->family_id);
                    if ($family) {
                        $this->referrals->recordPending($family, $referralCodeInput);
                    }
                }

                return $u;
            });
        } catch (QueryException $e) {
            // 1062 / 23000: duplicate key (users_email_unique / users_username_unique) kaip paskutinis „backstop“
            if ($e->getCode() === '23000') {
                $msg = $e->getMessage();
                $errors = [];

                // saugiau per DB užklausas, ne tik per tekstą
                $parentEmailExists = User::where('email', $parentEmail)->exists();
                $childEmailExists = $childEmail !== '' ? User::where('email', $childEmail)->exists() : false;
                $childUserExists = $childUsername !== '' ? User::where('username', $childUsername)->exists() : false;

                if ($parentEmailExists) {
                    $errors['email'] = [__('auth.emailAlreadyRegistered')];
                }
                if ($childEmailExists) {
                    $errors['child_email'] = [__('validation.childEmailUnique')];
                }
                if ($childUserExists) {
                    $errors['child_username'] = [__('validation.childUsernameUnique')];
                }

                if (empty($errors)) {
                    // atsarginis variantas: bent jau bendrinė žinutė
                    if (str_contains($msg, 'users_email_unique')) {
                        $errors['email'] = [__('auth.emailAlreadyRegistered')];
                    } elseif (str_contains($msg, 'users_username_unique')) {
                        $errors['child_username'] = [__('validation.childUsernameUnique')];
                    } else {
                        $errors['email'] = [__('auth.emailAlreadyRegistered')];
                    }
                }

                throw ValidationException::withMessages($errors);
            }

            // kitos DB klaidos: tegu būna 500, kad pamatytum loguose
            throw $e;
        }

        // 4) Sėkminga registracija
        try {
            $adminEmail = config('services.admin_notifications.email');
            if ($adminEmail) {
                Notification::route('mail', $adminEmail)
                    ->notify(new NewFamilyRegistered($user, [
                        'role_in_family' => $validated['role_in_family'] ?? null,
                        'add_child_now' => $addChildNow,
                        'child_name' => $validated['child_name'] ?? null,
                        'child_email' => $childEmail ?: null,
                        'child_username' => $childUsername ?: null,
                        'ip' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                    ]));
            }
        } catch (\Throwable $e) {
            Log::warning('new_family_notification_failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        event(new Registered($user));
        Auth::login($user, true);

        // Redirect to onboarding for new parent users
        return redirect()->intended(route('onboarding'))
            ->with('just_registered', 'email');
    }

    private function generateReferralCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (Family::where('referral_code', $code)->exists());

        return $code;
    }
}
