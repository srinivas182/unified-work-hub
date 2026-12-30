<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * Plain rate limits are counted per route (ThrottlePerRoute): one route's visitors or one
 * person's work elsewhere never uses up another route's limit.
 */
beforeEach(function (): void {
    Route::middleware('throttle:2,10')->get('/_throttle/a', fn () => 'a')->name('test.throttle.a');
    Route::middleware('throttle:2,10')->get('/_throttle/b', fn () => 'b')->name('test.throttle.b');
});

it('keeps a separate count for each route, from the same address', function (): void {
    $this->get('/_throttle/a')->assertOk();
    $this->get('/_throttle/a')->assertOk();
    $this->get('/_throttle/a')->assertStatus(429);
    $this->get('/_throttle/b')->assertOk(); // not used up by route a
});
