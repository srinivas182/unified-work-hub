<?php

declare(strict_types=1);

namespace App\Modules\Expenses;

/**
 * What can be claimed (Sprint 43C). Some VAT can't be claimed back in South
 * Africa: fuel is zero-rated, and VAT on meals and entertainment is denied
 * (VAT Act s17(2)(a)), so those claims carry no VAT for the books.
 */
final class Categories
{
    /** key => [label, VAT can be claimed back, default account code in the books] */
    public const ALL = [
        'fuel' => ['Fuel', false, '6450'],
        'tolls_parking' => ['Tolls and parking', true, '6700'],
        'travel' => ['Flights, Uber and taxis', true, '6700'],
        'accommodation' => ['Accommodation', true, '6700'],
        'meals' => ['Meals and refreshments', false, '6850'],
        'phone' => ['Phone and data', true, '6650'],
        'software' => ['Software and subscriptions', true, '6200'],
        'stationery' => ['Stationery and printing', true, '6800'],
        'materials' => ['Materials and tools', true, '5200'],
        'other' => ['Other', true, '6900'],
        'km' => ['Kilometres in my own car', false, '6450'],
    ];

    public static function label(string $key): string
    {
        return self::ALL[$key][0] ?? 'Other';
    }

    public static function vatClaimable(string $key): bool
    {
        return self::ALL[$key][1] ?? true;
    }

    public static function accountCode(string $key): string
    {
        return self::ALL[$key][2] ?? '6900';
    }
}
