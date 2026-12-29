<?php

declare(strict_types=1);

use App\Modules\Hq\Models\HqStaff;
use App\Support\Security\TestTwoFactorCode;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/* Test servers can use a fixed two-step code instead of an authenticator app; production never accepts it. */
function fixedCodeStaff(): HqStaff
{
    $staff = HqStaff::create(['name' => 'Muzi', 'email' => 'muzi@uwh.example', 'password' => 'twelve-chars!', 'role' => 'owner']);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();

    return $staff;
}

function fixedCodeSignIn(string $code): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => 'muzi@uwh.example', 'password' => 'twelve-chars!', 'code' => $code]);
}

it('is off unless a six-digit code is set', function (): void {
    config(['uwh.identity.test_two_factor_code' => '']);
    expect(TestTwoFactorCode::code())->toBeNull()->and(TestTwoFactorCode::matches('123456'))->toBeFalse();
    config(['uwh.identity.test_two_factor_code' => '12345']);
    expect(TestTwoFactorCode::code())->toBeNull();
    config(['uwh.identity.test_two_factor_code' => '123456']);
    expect(TestTwoFactorCode::matches('123 456'))->toBeTrue()->and(TestTwoFactorCode::matches('654321'))->toBeFalse();
});

it('lets HQ staff sign in with the fixed code on a test server', function (): void {
    fixedCodeStaff();
    config(['uwh.identity.test_two_factor_code' => '123456']);
    fixedCodeSignIn('654321')->assertStatus(422);
    fixedCodeSignIn('123456')->assertOk();
});

it('never accepts the fixed code in production', function (): void {
    fixedCodeStaff();
    config(['uwh.identity.test_two_factor_code' => '123456']);
    app()->detectEnvironment(fn (): string => 'production');
    expect(TestTwoFactorCode::code())->toBeNull()->and(TestTwoFactorCode::matches('123456'))->toBeFalse();
    expect(fixedCodeSignIn('123456')->isSuccessful())->toBeFalse();
    app()->detectEnvironment(fn (): string => 'testing');
});

it('doesn’t force two-step set-up on a test server, and does everywhere else', function (): void {
    HqStaff::create(['name' => 'New', 'email' => 'new@uwh.example', 'password' => 'twelve-chars!', 'role' => 'owner']);
    $signIn = fn (): TestResponse => test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => 'new@uwh.example', 'password' => 'twelve-chars!']);

    config(['uwh.identity.test_two_factor_code' => '123456']);
    $signIn()->assertOk()->assertJsonPath('two_factor_setup_required', false);
    test()->withHeader('Origin', 'http://hq.uwh.test')->getJson('http://hq.uwh.test/api/v1/hq/customers')->assertOk();

    test()->flushSession();
    app('auth')->forgetGuards();
    config(['uwh.identity.test_two_factor_code' => '']);
    $signIn()->assertOk()->assertJsonPath('two_factor_setup_required', true);
    test()->withHeader('Origin', 'http://hq.uwh.test')->getJson('http://hq.uwh.test/api/v1/hq/customers')->assertForbidden();
});
