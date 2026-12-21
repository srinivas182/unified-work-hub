<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create();
    $this->device = ['device_name' => 'Muzi’s Samsung', 'device_id' => str_repeat('d', 36)];
});

function mobileSignIn(Workspace $ws, string $email, array $device): array
{
    return test()->postJson($ws->url('auth/mobile/sign-in'), ['identifier' => $email, 'password' => UserFactory::PASSWORD, ...$device])
        ->assertOk()->json();
}

it('issues a 15-minute access token and a refresh token', function (): void {
    $body = mobileSignIn($this->ws, (string) $this->ws->owner->email, $this->device);

    expect($body['status'])->toBe('signed_in')->and($body['tokens']['expires_in'])->toBe(900);

    $this->withToken($body['tokens']['access_token'])->getJson($this->ws->url('me'))->assertOk();
});

it('does not start a web session for mobile sign-in', function (): void {
    mobileSignIn($this->ws, (string) $this->ws->owner->email, $this->device);
    $this->app['auth']->forgetGuards();

    $this->getJson($this->ws->url('me'))->assertUnauthorized();
});

it('rotates refresh tokens and signs the phone out when one is reused', function (): void {
    $first = mobileSignIn($this->ws, (string) $this->ws->owner->email, $this->device)['tokens'];

    $second = $this->postJson($this->ws->url('auth/mobile/refresh'), ['refresh_token' => $first['refresh_token']])->assertOk()->json('tokens');
    expect($second['refresh_token'])->not->toBe($first['refresh_token']);

    // The old access token died with the refresh.
    $this->app['auth']->forgetGuards();
    $this->withToken($first['access_token'])->getJson($this->ws->url('me'))->assertUnauthorized();

    // Reusing the old refresh token means it was stolen: the whole chain is revoked.
    $this->postJson($this->ws->url('auth/mobile/refresh'), ['refresh_token' => $first['refresh_token']])->assertUnauthorized();
    $this->postJson($this->ws->url('auth/mobile/refresh'), ['refresh_token' => $second['refresh_token']])->assertUnauthorized();
    $this->app['auth']->forgetGuards();
    $this->withToken($second['access_token'])->getJson($this->ws->url('me'))->assertUnauthorized();
});

it('rejects expired access tokens', function (): void {
    $tokens = mobileSignIn($this->ws, (string) $this->ws->owner->email, $this->device)['tokens'];

    $this->travel(16)->minutes();

    $this->withToken($tokens['access_token'])->getJson($this->ws->url('me'))->assertUnauthorized();
    $this->postJson($this->ws->url('auth/mobile/refresh'), ['refresh_token' => $tokens['refresh_token']])->assertOk();
});

it('finishes two-step sign-in with the challenge token', function (): void {
    $secret = app(TwoFactorService::class)->begin($this->ws->owner)['secret'];
    app(TwoFactorService::class)->confirm($this->ws->owner->fresh(), totp($secret));

    $body = mobileSignIn($this->ws, (string) $this->ws->owner->email, $this->device);
    expect($body['status'])->toBe('two_factor_required')->and($body)->not->toHaveKey('tokens');

    $this->postJson($this->ws->url('auth/mobile/two-factor-challenge'), [
        'challenge_token' => $body['challenge_token'], 'code' => totp($secret, 1), ...$this->device,
    ])->assertOk()->assertJsonStructure(['tokens' => ['access_token', 'refresh_token']]);
});

it('rejects a tampered or expired challenge token', function (): void {
    $this->postJson($this->ws->url('auth/mobile/two-factor-challenge'), ['challenge_token' => 'nonsense', 'code' => '123456', ...$this->device])
        ->assertStatus(409);
});

it('signs the phone out', function (): void {
    $tokens = mobileSignIn($this->ws, (string) $this->ws->owner->email, $this->device)['tokens'];

    $this->withToken($tokens['access_token'])->postJson($this->ws->url('auth/mobile/sign-out'))->assertOk();
    $this->app['auth']->forgetGuards();

    $this->withToken($tokens['access_token'])->getJson($this->ws->url('me'))->assertUnauthorized();
    $this->postJson($this->ws->url('auth/mobile/refresh'), ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
});

it('lists signed-in phones and signs one out from another device', function (): void {
    $tokens = mobileSignIn($this->ws, (string) $this->ws->owner->email, $this->device)['tokens'];

    $phones = $this->withToken($tokens['access_token'])->getJson($this->ws->url('me/devices'))->assertOk()->json('data.signed_in_phones');
    expect($phones)->toHaveCount(1)->and($phones[0]['name'])->toBe('Muzi’s Samsung');

    $this->withToken($tokens['access_token'])->deleteJson($this->ws->url('me/devices/phones/'.$phones[0]['id']))->assertOk();
    $this->postJson($this->ws->url('auth/mobile/refresh'), ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
});
