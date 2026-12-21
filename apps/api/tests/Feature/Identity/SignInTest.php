<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Notifications\NewDeviceSignIn;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
});

it('signs in with email and password and keeps the session', function (): void {
    signInWeb($this->ws, strtoupper((string) $this->ws->owner->email))
        ->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonPath('user.id', $this->ws->owner->id);

    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->assertOk();
});

it('signs in with a South African cell number in any common format', function (): void {
    $user = UserFactory::new()->create(['email' => null, 'phone' => '+27821234567']);
    $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions', $user);

    signInWeb($this->ws, '082 123 4567')->assertOk()->assertJsonPath('status', 'signed_in');
});

it('gives the same answer for a wrong password, an unknown person and a non-member', function (): void {
    $outsider = UserFactory::new()->create();

    $responses = [
        signInWeb($this->ws, (string) $this->ws->owner->email, 'wrong password here'),
        signInWeb($this->ws, 'nobody@example.com'),
        signInWeb($this->ws, (string) $outsider->email),
    ];

    foreach ($responses as $response) {
        $response->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/sign-in-failed');
    }
    expect(array_unique(array_map(fn ($r) => $r->json('detail'), $responses)))->toHaveCount(1);
});

it('pauses sign-in after five wrong passwords', function (): void {
    foreach (range(1, 5) as $_) {
        signInWeb($this->ws, (string) $this->ws->owner->email, 'wrong password here')->assertUnprocessable();
    }

    signInWeb($this->ws, (string) $this->ws->owner->email)
        ->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/too-many-requests');
});

it('requires a signed-in member for private endpoints', function (): void {
    $this->getJson($this->ws->url('me'))->assertUnauthorized()
        ->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/unauthenticated');
});

it('signs out', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();

    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('auth/sign-out'))->assertOk();
    $this->app['auth']->forgetGuards();

    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->assertUnauthorized();
});

it('emails the person when a new device signs in, but not for their first device', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
    Notification::assertNothingSentTo($this->ws->owner);

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->withUnencryptedCookie('uwh_device', str_repeat('b', 40));
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();

    Notification::assertSentTo($this->ws->owner, NewDeviceSignIn::class);
});

it('answers 404 for addresses this cell does not serve', function (): void {
    $this->postJson('http://unknown.uwh.test/api/v1/auth/sign-in', ['identifier' => 'a@b.co', 'password' => 'x'])
        ->assertNotFound();
});
