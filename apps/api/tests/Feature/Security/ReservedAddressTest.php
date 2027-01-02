<?php

declare(strict_types=1);

use App\Support\Security\ReservedAddressGuard;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

/* 2 Jan 2027: made-up addresses (sample people on test servers) never reach Brevo. */

it('knows which addresses can never exist', function (): void {
    foreach (['lerato@example.invalid', 'a@sowetoprimary.example.invalid', 'x@demo.invalid', 'y@shop.test', 'z@example.com', 'q@mail.example.org', 'w@localhost'] as $a) {
        expect(ReservedAddressGuard::reserved($a))->toBeTrue($a);
    }
    foreach (['srinivas@mayuraconsultancy.com', 'me@gmail.com', 'a@testing.co.za', 'b@myexample.com', 'c@invalid.co.za'] as $a) {
        expect(ReservedAddressGuard::reserved($a))->toBeFalse($a);
    }
});

it('drops made-up recipients, sends to the real ones, and sends nothing when none are left', function (): void {
    config(['mail.default' => 'array']);
    $sent = [];
    Event::listen(MessageSent::class, function (MessageSent $e) use (&$sent): void {
        $sent[] = array_map(fn ($a) => $a->getAddress(), $e->message->getTo());
    });
    Mail::raw('Hello', fn ($m) => $m->to(['lerato@example.invalid', 'srini@mayuraconsultancy.com'])->subject('Mixed'));
    Mail::raw('Hello', fn ($m) => $m->to('thabo@example.invalid')->subject('Only made-up'));
    expect($sent)->toBe([['srini@mayuraconsultancy.com']]);
});
