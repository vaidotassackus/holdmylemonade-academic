<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AccountSecurityService
{
    public function changePassword(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->getConnection()->transaction(function () use ($user, $password): void {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            $user->tokens()->delete();
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();

            // Magic links and password-reset links share this token broker.
            if ($user->email) {
                Password::broker()->deleteToken($user);
            }
        });
    }
}
