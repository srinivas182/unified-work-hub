<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\HandoffService;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
});

function codeFrom(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    return (string) $q['code'];
}

it('moves to the other company’s address already signed in, without asking for the code again', function (): void {
    $two = app(TwoFactorService::class);
    $secret = $two->begin($this->ws->owner)['secret'];
    $two->confirm($this->ws->owner->fresh(), totp($secret));

    signInWeb($this->ws, (string) $this->ws->owner->email)->assertJsonPath('status', 'two_factor_required');
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/two-factor-challenge'), ['code' => totp($secret, 1)])->assertOk();

    $url = $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/switch-company'), ['company_id' => $this->ws->companyId('Julocode')])
        ->assertOk()->json('url');
    expect($url)->toStartWith('https://julocode.uwh.test/welcome?code=');

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $julocode = 'http://'.$this->ws->companyHost('Julocode');
    $this->withHeader('Origin', $julocode)->postJson($julocode.'/api/v1/auth/handoff', ['code' => codeFrom($url)])
        ->assertOk()->assertJsonPath('status', 'signed_in');
    $this->withHeader('Origin', $julocode)->getJson($julocode.'/api/v1/me')->assertOk();
});

it('asks for the code when a handoff did not come from a verified session', function (): void {
    $two = app(TwoFactorService::class);
    $secret = $two->begin($this->ws->owner)['secret'];
    $two->confirm($this->ws->owner->fresh(), totp($secret));
    $code = app(HandoffService::class)->create($this->ws->owner, $this->ws->group->id);

    $julocode = 'http://'.$this->ws->companyHost('Julocode');
    $this->withHeader('Origin', $julocode)->postJson($julocode.'/api/v1/auth/handoff', ['code' => $code])
        ->assertOk()->assertJsonPath('status', 'two_factor_required');
});

it('switches in place on the same address and for companies without their own', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email);

    // The group's first company has no address of its own (it uses the group's).
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/switch-company'), ['company_id' => $this->ws->companyId('Gatsheni Holdings')])
        ->assertOk()->assertExactJson(['url' => null]);
});

it('always switches in place on mobile', function (): void {
    $token = $this->postJson($this->ws->url('auth/mobile/sign-in'), [
        'identifier' => $this->ws->owner->email, 'password' => UserFactory::PASSWORD, 'device_name' => 'Phone', 'device_id' => str_repeat('m', 36),
    ])->json('tokens.access_token');

    $this->withToken($token)->postJson($this->ws->url('auth/switch-company'), ['company_id' => $this->ws->companyId('Julocode')])
        ->assertOk()->assertExactJson(['url' => null]);
});

it('refuses companies the person can’t see', function (): void {
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    signInWeb($this->ws, (string) $staff->email);

    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/switch-company'), ['company_id' => $this->ws->companyId('Julocode')])
        ->assertForbidden();
});
