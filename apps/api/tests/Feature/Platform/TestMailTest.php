<?php

declare(strict_types=1);

use App\Modules\Identity\Notifications\ResetPassword;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/* 2 Jan 2027: Settings → Test emails, on test servers only. */

beforeEach(function (): void {
    config(['mail.default' => 'array']);
    $this->ws = Workspace::create();
    $this->origin = 'http://'.$this->ws->host();
});

function keepTestMailFor(Workspace $ws, string $to, string $subject, string $body): void
{
    $ws->within(fn () => Mail::html($body, fn ($m) => $m->to($to)->subject($subject)));
}

it('keeps what would have gone to made-up addresses, with links and codes, for owners only', function (): void {
    config(['uwh.identity.test_two_factor_code' => '123456']);
    keepTestMailFor($this->ws, 'bongani@example.invalid', 'Reset your password', '<p>Use <a href="https://gatsheni.uwh.test/reset-password?token=abc">this link</a>. Your code is 482913.</p>');
    keepTestMailFor($this->ws, 'real@mayuraconsultancy.com', 'Real one', '<p>Hello</p>');

    actAs($this->ws, $this->ws->owner);
    $mails = api('GET', 'test-emails')->assertOk()->json('data');
    expect($mails)->toHaveCount(1)
        ->and($mails[0]['to'])->toBe(['bongani@example.invalid'])
        ->and($mails[0]['links'])->toBe(['https://gatsheni.uwh.test/reset-password?token=abc'])
        ->and($mails[0]['codes'])->toBe(['482913'])
        ->and(api('GET', 'me')->json('data.test_server'))->toBeTrue();

    actAs($this->ws, $this->ws->addMember('staff'));
    api('GET', 'test-emails')->assertForbidden();

    $other = Workspace::create();
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url('test-emails'))->assertOk()->assertJsonCount(0, 'data');
});

it('keeps nothing and has no page when it isn’t a test server', function (): void {
    config(['uwh.identity.test_two_factor_code' => '']);
    keepTestMailFor($this->ws, 'bongani@example.invalid', 'Reset your password', 'x');
    actAs($this->ws, $this->ws->owner);
    api('GET', 'test-emails')->assertNotFound();
    expect(api('GET', 'me')->json('data.test_server'))->toBeFalse();
});

it('keeps background emails too, in the workspace that sent them', function (): void {
    config(['uwh.identity.test_two_factor_code' => '123456']);
    $this->ws->within(fn () => Notification::route('mail', 'bongani@example.invalid')
        ->notify(new ResetPassword('https://gatsheni.uwh.test/reset-password?token=queued')));

    actAs($this->ws, $this->ws->owner);
    expect(api('GET', 'test-emails')->assertOk()->json('data.0.links'))->toBe(['https://gatsheni.uwh.test/reset-password?token=queued']);

    $other = Workspace::create();
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url('test-emails'))->assertOk()->assertJsonCount(0, 'data');
});
