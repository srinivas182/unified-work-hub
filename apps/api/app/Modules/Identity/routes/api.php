<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\CompanySwitchController;
use App\Modules\Identity\Http\Controllers\ConfirmItIsYouController;
use App\Modules\Identity\Http\Controllers\DeviceController;
use App\Modules\Identity\Http\Controllers\GroupSecurityController;
use App\Modules\Identity\Http\Controllers\InvitationController;
use App\Modules\Identity\Http\Controllers\InviteLinkController;
use App\Modules\Identity\Http\Controllers\KeepDemoController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Identity\Http\Controllers\MobileAuthController;
use App\Modules\Identity\Http\Controllers\PasskeyController;
use App\Modules\Identity\Http\Controllers\PasswordResetController;
use App\Modules\Identity\Http\Controllers\PeopleController;
use App\Modules\Identity\Http\Controllers\PrivacyController;
use App\Modules\Identity\Http\Controllers\PushTokenController;
use App\Modules\Identity\Http\Controllers\RoleController;
use App\Modules\Identity\Http\Controllers\SignInController;
use App\Modules\Identity\Http\Controllers\SignUpController;
use App\Modules\Identity\Http\Controllers\SocialSignInController;
use App\Modules\Identity\Http\Controllers\SsoController;
use App\Modules\Identity\Http\Controllers\TwoFactorController;
use App\Modules\Identity\Http\Controllers\WebsiteBotController;
use App\Modules\Identity\Services\SocialSignIn;
use Illuminate\Support\Facades\Route;

// Shared address (app.<platform domain>): no workspace yet.
Route::middleware(['shared.host'])->group(function (): void {
    Route::post('sign-up', [SignUpController::class, 'store'])->middleware(['throttle:sign-up', 'human-check'])->name('sign-up.store');
    Route::post('sign-up/confirm', [SignUpController::class, 'confirm'])->middleware('throttle:sign-up-confirm')->name('sign-up.confirm');
    Route::get('sign-up/options', [SignUpController::class, 'options'])->middleware('throttle:60,1')->name('sign-up.options');
    Route::post('website/demo', [SignUpController::class, 'demo'])->middleware(['throttle:demo', 'human-check'])->name('website.demo');
    // Sprint 30E: the website bot and demo booking.
    Route::post('website/ask', [WebsiteBotController::class, 'ask'])->middleware('throttle:website-bot')->name('website.ask');
    Route::get('website/demo-days', [WebsiteBotController::class, 'demoDays'])->name('website.demo-days');
    Route::get('website/privacy', [WebsiteBotController::class, 'privacy'])->middleware('throttle:60,1')->name('website.privacy');
    Route::get('website/status', [WebsiteBotController::class, 'status'])->middleware('throttle:60,1')->name('website.status');
    Route::post('website/demo-request', [WebsiteBotController::class, 'bookDemo'])->middleware(['throttle:demo', 'human-check'])->name('website.demo-request');
    Route::post('sign-up/social/{provider}/start', [SignUpController::class, 'socialStart'])->whereIn('provider', SocialSignIn::PROVIDERS)->middleware('throttle:sign-up')->name('sign-up.social.start');
    Route::get('auth/social/sign-up/callback', [SignUpController::class, 'socialCallback'])->middleware('throttle:30,1')->name('sign-up.social.callback');
});

// Google and Microsoft return to one shared address; it only bounces to the workspace (ADR-0039).
Route::get('auth/social/relay', [SocialSignInController::class, 'relay'])->middleware('throttle:30,1')->name('auth.social.relay');

// A workspace's own address.
Route::middleware(['tenant'])->group(function (): void {
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::get('options', [SocialSignInController::class, 'options'])->middleware('throttle:60,1')->name('options');
        Route::post('social/{provider}/start', [SocialSignInController::class, 'start'])->whereIn('provider', SocialSignIn::PROVIDERS)->middleware('throttle:20,1')->name('social.start');
        Route::get('social/callback', [SocialSignInController::class, 'callback'])->middleware('throttle:30,1')->name('social.callback');
        Route::post('sso/check', [SsoController::class, 'check'])->middleware('throttle:60,1')->name('sso.check');
        Route::post('sso/start', [SsoController::class, 'start'])->middleware('throttle:20,1')->name('sso.start');
        Route::get('sso/callback', [SsoController::class, 'callback'])->middleware('throttle:30,1')->name('sso.callback');
        Route::post('passkey/options', [PasskeyController::class, 'signInOptions'])->middleware('throttle:30,1')->name('passkey.options');
        Route::post('passkey', [PasskeyController::class, 'signIn'])->middleware('throttle:30,1')->name('passkey');
        Route::post('sign-in', [SignInController::class, 'store'])->name('sign-in');
        Route::post('two-factor-challenge', [SignInController::class, 'twoFactor'])->name('two-factor-challenge');
        Route::post('handoff', [SignInController::class, 'handoff'])->middleware('throttle:sign-up-confirm')->name('handoff');
        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->name('forgot-password');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:sign-up-confirm')->name('reset-password');

        Route::prefix('mobile')->name('mobile.')->group(function (): void {
            Route::post('sign-in', [MobileAuthController::class, 'signIn'])->name('sign-in');
            Route::post('two-factor-challenge', [MobileAuthController::class, 'twoFactor'])->name('two-factor-challenge');
            Route::post('refresh', [MobileAuthController::class, 'refresh'])->name('refresh');
            Route::post('handoff', [MobileAuthController::class, 'handoff'])->middleware('throttle:sign-up-confirm')->name('handoff');
        });
    });

    Route::get('invite-links/open/{token}', [InviteLinkController::class, 'show'])->middleware('throttle:invitation-open')->name('invite-links.open');
    Route::post('invite-links/open/{token}/join', [InviteLinkController::class, 'join'])->middleware('throttle:sign-up')->name('invite-links.join');
    Route::post('invite-links/confirm-email', [InviteLinkController::class, 'confirmEmail'])->middleware('throttle:sign-up')->name('invite-links.confirm-email');

    Route::get('invitations/open/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitation-open')->name('invitations.open');
    Route::post('invitations/open/{token}/accept', [InvitationController::class, 'acceptAsNew'])->middleware('throttle:invitation-open')->name('invitations.accept-new');

    Route::get('privacy/copies/{privacyRequest}/file', [PrivacyController::class, 'file'])->whereUuid('privacyRequest')->middleware(['signed', 'throttle:20,1'])->name('privacy.file');

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::get('me/privacy', [PrivacyController::class, 'mine'])->name('me.privacy.show');
        Route::post('me/privacy/export', [PrivacyController::class, 'export'])->middleware(['throttle:3,60', 'recent-auth'])->name('me.privacy.export');
        Route::post('me/privacy/delete', [PrivacyController::class, 'askToDelete'])->middleware(['throttle:3,60', 'recent-auth'])->name('me.privacy.delete');
        Route::get('privacy-requests', [PrivacyController::class, 'index'])->name('privacy-requests.index');
        Route::post('privacy-requests/{privacyRequest}/approve', [PrivacyController::class, 'approve'])->whereUuid('privacyRequest')->middleware('recent-auth')->name('privacy-requests.approve');
        Route::post('privacy-requests/{privacyRequest}/decline', [PrivacyController::class, 'decline'])->whereUuid('privacyRequest')->name('privacy-requests.decline');

        Route::post('auth/sign-out', [SignInController::class, 'destroy'])->name('auth.sign-out');
        Route::post('auth/mobile/sign-out', [MobileAuthController::class, 'signOut'])->name('auth.mobile.sign-out');

        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::post('me/keep', [KeepDemoController::class, 'store'])->middleware('throttle:sign-up')->name('me.keep');
        Route::post('me/keep/confirm', [KeepDemoController::class, 'confirm'])->middleware('throttle:sign-up-confirm')->name('me.keep.confirm');
        Route::post('me/push-tokens', [PushTokenController::class, 'store'])->middleware('throttle:20,1')->name('me.push-tokens.store');
        Route::delete('me/push-tokens', [PushTokenController::class, 'destroy'])->name('me.push-tokens.destroy');
        Route::post('auth/switch-company', CompanySwitchController::class)->name('auth.switch-company');
        Route::post('me/two-factor', [TwoFactorController::class, 'store'])->name('me.two-factor.store');
        Route::post('me/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('me.two-factor.confirm');
        // POST, not DELETE: some proxies drop DELETE bodies, and this needs the password.
        Route::post('me/two-factor/disable', [TwoFactorController::class, 'destroy'])->name('me.two-factor.destroy');
        Route::post('me/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('me.two-factor.recovery-codes');

        Route::get('me/confirm', [ConfirmItIsYouController::class, 'show'])->name('me.confirm.show');
        Route::post('me/confirm', [ConfirmItIsYouController::class, 'store'])->middleware('throttle:20,1')->name('me.confirm.store');
        Route::post('me/confirm/passkey', [ConfirmItIsYouController::class, 'passkeyOptions'])->middleware('throttle:20,1')->name('me.confirm.passkey');

        Route::get('me/passkeys', [PasskeyController::class, 'index'])->name('me.passkeys.index');
        Route::post('me/passkeys/options', [PasskeyController::class, 'options'])->middleware('throttle:10,1')->name('me.passkeys.options');
        Route::post('me/passkeys', [PasskeyController::class, 'store'])->middleware('throttle:10,1')->name('me.passkeys.store');
        Route::delete('me/passkeys/{passkey}', [PasskeyController::class, 'destroy'])->whereUuid('passkey')->name('me.passkeys.destroy');

        Route::get('me/social-accounts', [SocialSignInController::class, 'index'])->name('me.social-accounts.index');
        Route::post('me/social-accounts/{provider}', [SocialSignInController::class, 'connect'])->whereIn('provider', SocialSignIn::PROVIDERS)->middleware('throttle:10,1')->name('me.social-accounts.connect');
        Route::delete('me/social-accounts/{provider}', [SocialSignInController::class, 'destroy'])->whereIn('provider', SocialSignIn::PROVIDERS)->name('me.social-accounts.destroy');

        Route::get('me/devices', [DeviceController::class, 'index'])->name('me.devices.index');
        Route::delete('me/devices/phones/{family}', [DeviceController::class, 'destroyPhone'])->whereUuid('family')->name('me.devices.destroy-phone');
        Route::post('me/devices/sign-out-others', [DeviceController::class, 'signOutOthers'])->name('me.devices.sign-out-others');

        Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
        Route::post('invitations', [InvitationController::class, 'store'])->middleware('throttle:invitations')->name('invitations.store');
        Route::post('invitations/import', [InvitationController::class, 'import'])->middleware('throttle:uploads')->name('invitations.import');
        Route::post('invitations/bulk', [InvitationController::class, 'bulk'])->middleware('throttle:bulk-invitations')->name('invitations.bulk');
        Route::get('invite-links', [InviteLinkController::class, 'index'])->name('invite-links.index');
        Route::post('invite-links', [InviteLinkController::class, 'store'])->middleware('throttle:invitations')->name('invite-links.store');
        Route::delete('invite-links/{link}', [InviteLinkController::class, 'destroy'])->whereUuid('link')->name('invite-links.destroy');
        Route::post('invite-links/open/{token}/join-as-me', [InviteLinkController::class, 'joinAsMe'])->name('invite-links.join-me');
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->whereUuid('invitation')->name('invitations.destroy');
        Route::post('invitations/open/{token}/accept-as-me', [InvitationController::class, 'acceptAsMe'])->name('invitations.accept-me');

        Route::get('people', [PeopleController::class, 'index'])->name('people.index');
        Route::put('people/{membership}', [PeopleController::class, 'update'])->whereUuid('membership')->middleware('recent-auth')->name('people.update');
        Route::delete('people/{membership}', [PeopleController::class, 'destroy'])->whereUuid('membership')->middleware('recent-auth')->name('people.destroy');
        Route::get('people/{membership}/view-as', [PeopleController::class, 'viewAs'])->whereUuid('membership')->name('people.view-as');
        Route::post('people/{membership}/approve', [PeopleController::class, 'approve'])->whereUuid('membership')->name('people.approve');

        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->middleware('recent-auth')->name('roles.store');
        Route::put('roles/{role}', [RoleController::class, 'update'])->whereUuid('role')->middleware('recent-auth')->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereUuid('role')->middleware('recent-auth')->name('roles.destroy');

        Route::get('group/security', [GroupSecurityController::class, 'show'])->name('group.security.show');
        Route::get('group/sso', [SsoController::class, 'show'])->name('group.sso.show');
        Route::put('group/sso', [SsoController::class, 'update'])->middleware(['throttle:20,1', 'recent-auth'])->name('group.sso.update');
        Route::post('group/sso/test', [SsoController::class, 'test'])->name('group.sso.test');
        Route::delete('group/sso', [SsoController::class, 'destroy'])->middleware('recent-auth')->name('group.sso.destroy');
        Route::put('group/security', [GroupSecurityController::class, 'update'])->middleware('recent-auth')->name('group.security.update');
    });
});
