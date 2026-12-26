<?php

declare(strict_types=1);

use App\Modules\Hq\Models\HqPasskey;
use App\Modules\Hq\Models\HqStaff;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\FakePasskey;

/*
 * Sprint 54A-2 (ADR-0151): HQ passkeys, which a fake sign-in page can't
 * catch, and signing out after 30 minutes without activity.
 */
beforeEach(function (): void {
    $this->origin = 'http://hq.uwh.test';
    config(['uwh.web.scheme' => 'http', 'uwh.hq_idle_minutes' => 30]);
});

const PK_PASSWORD = 'a-very-long-hq-password';

function pkStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => PK_PASSWORD, 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();

    return $staff;
}

function pkSignIn(HqStaff $staff, int $offset = 0): TestResponse
{
    test()->flushSession();
    app('auth')->forgetGuards();

    return test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => PK_PASSWORD, 'code' => totp((string) $staff->two_factor_secret, $offset)]);
}

function pk(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

function hqPasskey(object $t): FakePasskey
{
    $options = pk('POST', 'passkeys/options', ['password' => PK_PASSWORD])->assertOk()->json('data');
    expect($options['rp']['id'])->toBe('hq.uwh.test')->and($options['authenticatorSelection']['userVerification'])->toBe('required');
    $device = new FakePasskey('hq.uwh.test', 'http://hq.uwh.test');
    pk('POST', 'passkeys', ['name' => 'Work laptop', 'credential' => $device->create($options)])->assertCreated();

    return $device;
}

it('adds a passkey after the password, then signs in with it alone', function (): void {
    $staff = pkStaff('admin');
    pkSignIn($staff)->assertOk();
    pk('POST', 'passkeys/options', ['password' => 'wrong'])->assertUnprocessable();
    $device = hqPasskey($this);
    pk('GET', 'passkeys')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Work laptop');

    pk('POST', 'sign-out')->assertOk();
    app('auth')->forgetGuards();
    pk('GET', 'overview')->assertUnauthorized();

    $start = pk('POST', 'sign-in/passkey/options')->assertOk()->json('data');
    pk('POST', 'sign-in/passkey', ['ticket' => $start['ticket'], 'credential' => $device->get($start['options'], $staff->id)])
        ->assertOk()->assertJsonPath('data.role', 'admin')->assertJsonPath('two_factor_setup_required', false);
    pk('GET', 'overview')->assertOk();
});

it('refuses a passkey made for another address, a used ticket, a stranger’s device and disabled staff', function (): void {
    $staff = pkStaff('admin');
    pkSignIn($staff)->assertOk();
    $device = hqPasskey($this);
    pk('POST', 'sign-out')->assertOk();
    app('auth')->forgetGuards();

    // A lookalike site: the browser reports its own origin, so the answer fails.
    $phished = new FakePasskey('hq.uwh.test', 'http://hq-uwh-login.example');
    $start = pk('POST', 'sign-in/passkey/options')->assertOk()->json('data');
    $answer = $phished->get($start['options'], $staff->id);
    $answer['id'] = $answer['rawId'] = HqPasskey::query()->value('credential_id');
    pk('POST', 'sign-in/passkey', ['ticket' => $start['ticket'], 'credential' => $answer])->assertUnprocessable()
        ->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/sign-in-failed');

    $start = pk('POST', 'sign-in/passkey/options')->assertOk()->json('data');
    $good = $device->get($start['options'], $staff->id);
    pk('POST', 'sign-in/passkey', ['ticket' => $start['ticket'], 'credential' => $good])->assertOk();
    pk('POST', 'sign-out')->assertOk();
    app('auth')->forgetGuards();
    pk('POST', 'sign-in/passkey', ['ticket' => $start['ticket'], 'credential' => $good])->assertUnprocessable(); // ticket used

    $staff->forceFill(['disabled_at' => now()])->save();
    $start = pk('POST', 'sign-in/passkey/options')->assertOk()->json('data');
    pk('POST', 'sign-in/passkey', ['ticket' => $start['ticket'], 'credential' => $device->get($start['options'], $staff->id)])->assertUnprocessable();
});

it('lets staff remove only their own passkeys', function (): void {
    $admin = pkStaff('admin');
    pkSignIn($admin)->assertOk();
    hqPasskey($this);
    $id = HqPasskey::query()->value('id');

    pkSignIn(pkStaff('support'))->assertOk();
    pk('DELETE', "passkeys/{$id}")->assertNotFound();
    pkSignIn($admin->refresh(), 1)->assertOk();
    pk('DELETE', "passkeys/{$id}")->assertOk();
    expect(HqPasskey::query()->count())->toBe(0);
});

it('signs HQ out after 30 minutes without activity, but not while in use', function (): void {
    pkSignIn(pkStaff('admin'))->assertOk();
    $this->travel(20)->minutes();
    pk('GET', 'overview')->assertOk();
    $this->travel(20)->minutes();
    pk('GET', 'overview')->assertOk(); // 20 minutes since the last request

    $this->travel(31)->minutes();
    pk('GET', 'overview')->assertUnauthorized()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/hq-idle');
    app('auth')->forgetGuards();
    pk('GET', 'overview')->assertUnauthorized();
});
