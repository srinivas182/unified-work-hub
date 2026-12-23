<?php

declare(strict_types=1);

use App\Modules\Leave\Services\Holidays;

/* Sprint 26A: South African public holidays, with Sunday holidays moving to Monday. */
it('knows the 2027 holidays, Easter and the Sunday moves', function (): void {
    $h = Holidays::southAfrica(2027);
    expect($h)->toMatchArray([
        '2027-01-01' => 'New Year’s Day',
        '2027-03-21' => 'Human Rights Day',
        '2027-03-22' => 'Human Rights Day (observed)',
        '2027-03-26' => 'Good Friday',
        '2027-03-29' => 'Family Day',
        '2027-12-26' => 'Day of Goodwill',
        '2027-12-27' => 'Day of Goodwill (observed)',
    ])->and(array_keys($h))->toBe(collect(array_keys($h))->sort()->values()->all());
});

it('moves Christmas on a Sunday past the Day of Goodwill', function (): void {
    $h = Holidays::southAfrica(2022);
    expect($h['2022-12-26'])->toBe('Day of Goodwill')->and($h['2022-12-27'])->toBe('Christmas Day (observed)');
});

it('includes declared election days', function (): void {
    expect(Holidays::southAfrica(2026))->toHaveKey('2026-11-04');
});
