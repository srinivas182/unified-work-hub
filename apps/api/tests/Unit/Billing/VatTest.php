<?php

declare(strict_types=1);

use App\Modules\Billing\Services\Vat;

$line = fn (int $qtyMilli, int $unit, string $code = 'standard', int $discount = 0, string $kind = 'item'): array => ['kind' => $kind, 'quantity_milli' => $qtyMilli, 'unit_price_minor' => $unit, 'discount_bp' => $discount, 'vat_code' => $code];

it('adds 15% VAT to prices that exclude it, rounding each line to the cent', function () use ($line): void {
    expect(Vat::line($line(24000, 189900), true, false))->toBe(['vat_code' => 'standard', 'vat_rate_bp' => 1500, 'net_minor' => 4557600, 'vat_minor' => 683640, 'total_minor' => 5241240])
        ->and(Vat::line($line(1500, 33333), true, false))->toMatchArray(['net_minor' => 50000, 'vat_minor' => 7500, 'total_minor' => 57500])
        ->and(Vat::line($line(1000, 1), true, false))->toMatchArray(['net_minor' => 1, 'vat_minor' => 0, 'total_minor' => 1])
        ->and(Vat::line($line(1000, 10), true, false))->toMatchArray(['vat_minor' => 2]); // 1.5c rounds up
});

it('takes VAT out of prices that include it', function () use ($line): void {
    expect(Vat::line($line(1000, 115000), true, true))->toMatchArray(['net_minor' => 100000, 'vat_minor' => 15000, 'total_minor' => 115000])
        ->and(Vat::line($line(1000, 9999), true, true))->toMatchArray(['net_minor' => 8695, 'vat_minor' => 1304, 'total_minor' => 9999]);
});

it('charges no VAT on zero-rated and exempt lines, or for a company not registered for VAT', function () use ($line): void {
    expect(Vat::line($line(1000, 50000, 'zero'), true, false))->toMatchArray(['vat_code' => 'zero', 'vat_rate_bp' => 0, 'vat_minor' => 0, 'total_minor' => 50000])
        ->and(Vat::line($line(1000, 50000, 'exempt'), true, false))->toMatchArray(['vat_code' => 'exempt', 'vat_minor' => 0])
        ->and(Vat::line($line(1000, 50000), false, false))->toMatchArray(['vat_code' => 'none', 'vat_minor' => 0, 'total_minor' => 50000])
        ->and(Vat::line($line(1000, 50000), false, true))->toMatchArray(['vat_code' => 'none', 'net_minor' => 50000, 'vat_minor' => 0]);
});

it('applies a line discount before VAT, and headings carry no money', function () use ($line): void {
    expect(Vat::line($line(2000, 100000, 'standard', 1000), true, false))->toMatchArray(['net_minor' => 180000, 'vat_minor' => 27000, 'total_minor' => 207000])
        ->and(Vat::line($line(1000, 100000, 'standard', 10000), true, false))->toMatchArray(['net_minor' => 0, 'total_minor' => 0])
        ->and(Vat::line($line(0, 0, 'standard', 0, 'heading'), true, false))->toMatchArray(['net_minor' => 0, 'vat_minor' => 0, 'total_minor' => 0]);
});

it('adds lines up to the totals and summarises VAT by kind', function () use ($line): void {
    $lines = [Vat::line($line(1000, 100000), true, false), Vat::line($line(3000, 33333), true, false), Vat::line($line(1000, 20000, 'zero'), true, false), Vat::line($line(0, 0, 'standard', 0, 'heading'), true, false)];
    $t = Vat::totals($lines);
    expect($t)->toMatchArray(['subtotal_minor' => 219999, 'vat_minor' => 30000, 'total_minor' => 249999])
        ->and($t['by_code'])->toBe([
            ['vat_code' => 'standard', 'net_minor' => 199999, 'vat_minor' => 30000],
            ['vat_code' => 'zero', 'net_minor' => 20000, 'vat_minor' => 0],
        ])
        ->and($t['subtotal_minor'] + $t['vat_minor'])->toBe($t['total_minor']);
});
