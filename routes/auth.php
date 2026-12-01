<?php

use App\Http\Controllers\Auth\AppTokenController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\MagicLinkController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasskeyAuthController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Auth\WebviewAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Registracija / login
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
    Route::post('auth/passkey/login/options', [PasskeyAuthController::class, 'loginOptions'])
        ->middleware('throttle:20,1')
        ->name('auth.passkey.login.options');
    Route::post('auth/passkey/login/verify', [PasskeyAuthController::class, 'loginVerify'])
        ->middleware('throttle:20,1')
        ->name('auth.passkey.login.verify');
    Route::post('magic-link/request', [MagicLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('magic-link.request');

    // „Pamiršau slaptažodį“
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');

    // Reset forma (su token)
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');

    // Reset submit
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.store');

});

// Google OAuth (available to app WebViews even if browser session is already authenticated)
Route::get('auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

Route::get('magic-link/consume', [MagicLinkController::class, 'consume'])
    ->middleware('throttle:6,1')
    ->name('magic-link.consume');

// Webview auth endpoints must be accessible even when the browser is already authenticated
Route::get('auth/webview/bridge', [WebviewAuthController::class, 'bridge'])
    ->middleware('throttle:30,1')
    ->name('auth.webview.bridge');
Route::post('auth/webview/complete', [WebviewAuthController::class, 'complete'])
    ->middleware('throttle:10,1')
    ->name('auth.webview.complete');
Route::match(['get', 'post'], 'auth/webview/consume', [WebviewAuthController::class, 'consume'])
    ->middleware('throttle:30,1')
    ->name('auth.webview.consume');

Route::middleware('auth')->group(function () {
    // El. pašto verifikacija
    Route::get('verify-email', EmailVerificationPromptController::class)->name('verification.notice');
    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')->name('verification.send');

    // Patvirtinti slaptažodį (apsaugoti jautrius veiksmus)
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    // Pakeisti slaptažodį jau prisijungus
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    // Atsijungimas
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // App shortcuts token for Siri (requires web session)
    Route::post('auth/app-token', [AppTokenController::class, 'store'])->name('auth.app-token');
});
