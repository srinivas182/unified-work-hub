<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create();
});

it('emails a reset link that sets a new password and signs out phones', function (): void {
    $user = $this->ws->owner;
    $refresh = $this->postJson($this->ws->url('auth/mobile/sign-in'), [
        'identifier' => $user->email, 'password' => UserFactory::PASSWORD, 'device_name' => 'Phone', 'device_id' => str_repeat('p', 36),
    ])->json('tokens.refresh_token');

    $this->postJson($this->ws->url('auth/forgot-password'), ['email' => $user->email])->assertStatus(202);

    $url = null;
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user, &$url): bool {
        $url = (string) $n->toMail($user)->actionUrl;

        return str_starts_with($url, 'https://'.$this->ws->host().'/reset-password?');
    });
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);

    $this->postJson($this->ws->url('auth/reset-password'), ['token' => $q['token'], 'email' => $q['email'], 'password' => 'brand new long passphrase'])
        ->assertOk();

    signInWeb($this->ws, (string) $user->email, 'brand new long passphrase')->assertOk();
    $this->postJson($this->ws->url('auth/mobile/refresh'), ['refresh_token' => $refresh])->assertUnauthorized();
});

it('answers the same way for unknown addresses and sends nothing', function (): void {
    $this->postJson($this->ws->url('auth/forgot-password'), ['email' => 'nobody@example.com'])
        ->assertStatus(202)->assertExactJson(['status' => 'check_email']);

    Notification::assertNothingSent();
});

it('sends nothing for people outside this workspace', function (): void {
    $outsider = UserFactory::new()->create();

    $this->postJson($this->ws->url('auth/forgot-password'), ['email' => $outsider->email])->assertStatus(202);

    Notification::assertNothingSent();
});

it('rejects a wrong reset token', function (): void {
    $this->postJson($this->ws->url('auth/reset-password'), ['token' => 'nope', 'email' => $this->ws->owner->email, 'password' => 'brand new long passphrase'])
        ->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/reset-failed');
});
