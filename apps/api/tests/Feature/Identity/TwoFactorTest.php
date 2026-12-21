<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\Membership;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create();
    $this->origin = 'http://'.$this->ws->host();
    $this->email = (string) $this->ws->owner->email;
});

/** Signs in on the web, sets up two-step sign-in, signs out. Returns [secret, recovery codes]. */
function enableTwoFactor(Workspace $ws, string $email): array
{
    $origin = 'http://'.$ws->host();
    signInWeb($ws, $email)->assertOk();
    $secret = test()->withHeader('Origin', $origin)->postJson($ws->url('me/two-factor'))->assertOk()
        ->assertJsonStructure(['data' => ['secret', 'otpauth_uri', 'qr_svg']])->json('data.secret');

    $codes = test()->withHeader('Origin', $origin)->postJson($ws->url('me/two-factor/confirm'), ['code' => totp($secret)])
        ->assertOk()->json('data.recovery_codes');

    test()->withHeader('Origin', $origin)->postJson($ws->url('auth/sign-out'))->assertOk();
    app('auth')->forgetGuards();

    return [$secret, $codes];
}

it('asks for a code after the password once two-step sign-in is on', function (): void {
    [$secret] = enableTwoFactor($this->ws, $this->email);

    signInWeb($this->ws, $this->email)->assertOk()->assertExactJson(['status' => 'two_factor_required']);
    // Not signed in yet.
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->assertUnauthorized();

    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => totp($secret, 1)])
        ->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonPath('user.two_factor_enabled', true);
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->assertOk();
});

it('accepts each code only once', function (): void {
    [$secret] = enableTwoFactor($this->ws, $this->email);
    $code = totp($secret, 1);

    signInWeb($this->ws, $this->email);
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => $code])->assertOk();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/sign-out'));
    app('auth')->forgetGuards();

    signInWeb($this->ws, $this->email);
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => $code])
        ->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/two-factor-code-wrong');
});

it('accepts a recovery code once', function (): void {
    [, $codes] = enableTwoFactor($this->ws, $this->email);
    expect($codes)->toHaveCount(10);

    signInWeb($this->ws, $this->email);
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => strtolower($codes[0])])->assertOk();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/sign-out'));
    app('auth')->forgetGuards();

    signInWeb($this->ws, $this->email);
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => $codes[0]])->assertUnprocessable();
});

it('pauses after five wrong codes', function (): void {
    enableTwoFactor($this->ws, $this->email);
    signInWeb($this->ws, $this->email);

    foreach (range(1, 5) as $_) {
        $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => '000000']);
    }

    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => '000000'])->assertStatus(429);
});

it('rejects a code without a password step first', function (): void {
    enableTwoFactor($this->ws, $this->email);

    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => '123456'])
        ->assertStatus(409)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/two-factor-expired');
});

it('needs the password to turn two-step sign-in off', function (): void {
    [$secret] = enableTwoFactor($this->ws, $this->email);
    signInWeb($this->ws, $this->email);
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => totp($secret, 1)]);

    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('me/two-factor/disable'), ['password' => 'not my password at all'])
        ->assertUnprocessable()->assertJsonPath('errors.password.0', 'That password isn’t right.');
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('me/two-factor/disable'), ['password' => UserFactory::PASSWORD])->assertOk();
});

it('makes people set it up first when the group requires it', function (): void {
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Gatsheni Holdings');
    $this->ws->requireTwoFactor();

    signInWeb($this->ws, (string) $staff->email)->assertOk()->assertJsonPath('status', 'two_factor_setup_required');

    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('invitations'))
        ->assertForbidden()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/two-factor-setup-required');
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->assertOk();

    $secret = $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('me/two-factor'))->json('data.secret');
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('me/two-factor/confirm'), ['code' => totp($secret)])->assertOk();

    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('invitations'))->assertOk();
});

it('lets only group owners change the sign-in rules', function (): void {
    $admin = $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Gatsheni Holdings');
    signInWeb($this->ws, (string) $admin->email);

    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('group/security'), ['require_two_factor' => true])->assertForbidden();
});
