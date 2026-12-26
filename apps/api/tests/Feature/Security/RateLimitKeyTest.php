<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 53G: phones on the same mobile network share one public address
 * (carrier-grade NAT is common in South Africa), so the API limit must keep
 * counting per person for phone tokens, and signed-in people get 300 a minute.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create();
});

function phoneToken(Workspace $ws, string $email): string
{
    return (string) test()->postJson($ws->url('auth/mobile/sign-in'), [
        'identifier' => $email, 'password' => UserFactory::PASSWORD,
        'device_name' => 'Phone', 'device_id' => (string) Str::uuid(),
    ])->assertOk()->json('tokens.access_token');
}

it('counts the API limit per person for phone tokens, not per network address', function (): void {
    $thabo = $this->ws->addMember('staff', 'Gatsheni Holdings');
    $a = phoneToken($this->ws, (string) $this->ws->owner->email);
    $b = phoneToken($this->ws, (string) $thabo->email);

    for ($i = 0; $i < 300; $i++) {
        $this->withToken($a)->getJson($this->ws->url('me'));
        app('auth')->forgetGuards();
    }
    $this->withToken($a)->getJson($this->ws->url('me'))->assertStatus(429);
    app('auth')->forgetGuards(); // each real request starts with fresh guards
    $this->withToken($b)->getJson($this->ws->url('me'))->assertOk();
});

it('still limits people who are not signed in by network address', function (): void {
    for ($i = 0; $i < 125; $i++) {
        $this->getJson($this->ws->url('auth/options'));
    }
    $this->getJson($this->ws->url('auth/options'))->assertStatus(429);
});
