<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

/*
 * Sprint 51 (ADR-0144): the load-test pipeline makes its own synthetic workspace on staging.
 */
it('makes a synthetic workspace and answers in one line of JSON for the pipeline', function (): void {
    expect(Artisan::call('uwh:load-test-workspace', ['--people' => 3, '--json' => true]))->toBe(0);
    $out = json_decode(trim(Artisan::output()), true, flags: JSON_THROW_ON_ERROR);
    expect($out)->toHaveKeys(['base_url', 'prefix', 'people', 'password'])
        ->and($out['people'])->toBe(3)
        ->and($out['prefix'])->toStartWith('loadtest-')
        ->and($out['base_url'])->toStartWith('https://load-test-')
        ->and(strlen($out['password']))->toBe(20);
});

it('never makes load-test data on production', function (): void {
    app()->detectEnvironment(fn () => 'production');
    expect(Artisan::call('uwh:load-test-workspace', ['--people' => 1, '--json' => true]))->toBe(1);
});
