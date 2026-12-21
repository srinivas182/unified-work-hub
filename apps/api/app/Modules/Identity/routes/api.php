<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\CompanySwitchController;
use App\Modules\Identity\Http\Controllers\DeviceController;
use App\Modules\Identity\Http\Controllers\GroupSecurityController;
use App\Modules\Identity\Http\Controllers\InvitationController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Identity\Http\Controllers\MobileAuthController;
use App\Modules\Identity\Http\Controllers\PasskeyController;
use App\Modules\Identity\Http\Controllers\PasswordResetController;
use App\Modules\Identity\Http\Controllers\SignInController;
use App\Modules\Identity\Http\Controllers\SignUpController;
use App\Modules\Identity\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

// Shared address (app.<platform domain>): no workspace yet.
Route::middleware(['shared.host'])->group(function (): void {
    Route::post('sign-up', [SignUpController::class, 'store'])->middleware('throttle:sign-up')->name('sign-up.store');
    Route::post('sign-up/confirm', [SignUpController::class, 'confirm'])->middleware('throttle:sign-up-confirm')->name('sign-up.confirm');
});

// A workspace's own address.
Route::middleware(['tenant'])->group(function (): void {
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('sign-in', [SignInController::class, 'store'])->name('sign-in');
        Route::post('two-factor-challenge', [SignInController::class, 'twoFactor'])->name('two-factor-challenge');
        Route::post('handoff', [SignInController::class, 'handoff'])->middleware('throttle:sign-up-confirm')->name('handoff');
        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->name('forgot-password');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:sign-up-confirm')->name('reset-password');

        Route::prefix('mobile')->name('mobile.')->group(function (): void {
            Route::post('sign-in', [MobileAuthController::class, 'signIn'])->name('sign-in');
            Route::post('two-factor-challenge', [MobileAuthController::class, 'twoFactor'])->name('two-factor-challenge');
            Route::post('refresh', [MobileAuthController::class, 'refresh'])->name('refresh');
        });
    });

    Route::get('invitations/open/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitation-open')->name('invitations.open');
    Route::post('invitations/open/{token}/accept', [InvitationController::class, 'acceptAsNew'])->middleware('throttle:invitation-open')->name('invitations.accept-new');

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::post('auth/sign-out', [SignInController::class, 'destroy'])->name('auth.sign-out');
        Route::post('auth/mobile/sign-out', [MobileAuthController::class, 'signOut'])->name('auth.mobile.sign-out');

        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::post('auth/switch-company', CompanySwitchController::class)->name('auth.switch-company');
        Route::post('me/two-factor', [TwoFactorController::class, 'store'])->name('me.two-factor.store');
        Route::post('me/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('me.two-factor.confirm');
        // POST, not DELETE: some proxies drop DELETE bodies, and this needs the password.
        Route::post('me/two-factor/disable', [TwoFactorController::class, 'destroy'])->name('me.two-factor.destroy');
        Route::post('me/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('me.two-factor.recovery-codes');

        Route::post('me/passkeys/options', [PasskeyController::class, 'options'])->name('me.passkeys.options');

        Route::get('me/devices', [DeviceController::class, 'index'])->name('me.devices.index');
        Route::delete('me/devices/phones/{family}', [DeviceController::class, 'destroyPhone'])->whereUuid('family')->name('me.devices.destroy-phone');
        Route::post('me/devices/sign-out-others', [DeviceController::class, 'signOutOthers'])->name('me.devices.sign-out-others');

        Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
        Route::post('invitations', [InvitationController::class, 'store'])->middleware('throttle:invitations')->name('invitations.store');
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->whereUuid('invitation')->name('invitations.destroy');
        Route::post('invitations/open/{token}/accept-as-me', [InvitationController::class, 'acceptAsMe'])->name('invitations.accept-me');

        Route::get('group/security', [GroupSecurityController::class, 'show'])->name('group.security.show');
        Route::put('group/security', [GroupSecurityController::class, 'update'])->name('group.security.update');
    });
});
