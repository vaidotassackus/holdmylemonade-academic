<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccountSecurityService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset form.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'email' => (string) $request->query('email', ''), // from URL ?email=
            'token' => (string) $request->route('token'),
        ]);
    }

    /**
     * Handle the new password submission.
     */
    public function store(Request $request, AccountSecurityService $security): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => [
                'required',
                'confirmed',
                Rules\Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised(),
            ],
        ], [
            'email.required' => __('auth.validation.emailRequired'),
            'password.required' => __('auth.validation.passwordRequired'),
            'password.confirmed' => __('auth.validation.passwordConfirmed'),
            'password.min' => __('auth.validation.passwordMin'),
        ]);

        $status = Password::reset(
            $validated,
            function ($user) use ($validated, $security) {
                $security->changePassword($user, $validated['password']);

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()
                ->route('login')
                ->with('status', __('auth.resetSuccess'));
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }
}
