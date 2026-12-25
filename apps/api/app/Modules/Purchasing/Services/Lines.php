<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\PurchaseRequestLine;
use App\Support\Money\Vat;

/**
 * Lines on requests and orders: what, how many, the price each and its VAT,
 * worked out with the same VAT maths as quotes and invoices.
 */
final class Lines
{
    /**
     * @param  list<array{description: string, quantity_milli: int, unit?: string|null, unit_price_minor: int, vat_code?: string|null, stock_item_id?: string|null}>  $input
     * @return array{lines: list<array{position: int, description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, stock_item_id: string|null, vat_code: string, vat_rate_bp: int, net_minor: int, vat_minor: int, total_minor: int}>, totals: array{subtotal_minor: int, vat_minor: int, total_minor: int}}
     */
    public static function work(array $input, bool $registered, bool $inclusive): array
    {
        $lines = [];
        foreach ($input as $l) {
            $description = trim($l['description']);
            if ($description === '') {
                continue;
            }
            $code = $l['vat_code'] ?? 'standard';
            $worked = Vat::line(['kind' => 'item', 'quantity_milli' => $l['quantity_milli'], 'unit_price_minor' => $l['unit_price_minor'], 'discount_bp' => 0,
                'vat_code' => in_array($code, Vat::CODES, true) ? $code : 'standard'], $registered, $inclusive);
            $unit = isset($l['unit']) ? trim($l['unit']) : '';
            $lines[] = ['position' => count($lines), 'description' => mb_substr($description, 0, 500), 'quantity_milli' => $l['quantity_milli'], 'unit' => $unit === '' ? null : $unit,
                'unit_price_minor' => $l['unit_price_minor'], 'stock_item_id' => isset($l['stock_item_id']) && is_string($l['stock_item_id']) ? $l['stock_item_id'] : null] + $worked;
        }
        $totals = Vat::totals($lines);

        return ['lines' => $lines, 'totals' => ['subtotal_minor' => $totals['subtotal_minor'], 'vat_minor' => $totals['vat_minor'], 'total_minor' => $totals['total_minor']]];
    }

    /** @return array{id: string, description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, vat_code: string, net_minor: int, vat_minor: int, total_minor: int, stock_item_id: string|null} */
    public static function present(PurchaseRequestLine|PurchaseOrderLine $l): array
    {
        return ['id' => $l->id, 'description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor,
            'vat_code' => $l->vat_code, 'net_minor' => $l->net_minor, 'vat_minor' => $l->vat_minor, 'total_minor' => $l->total_minor, 'stock_item_id' => $l->stock_item_id];
    }

    /** 2.5 for 2500 milli-units. */
    public static function quantity(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / 1000, 3, '.', ''), '0'), '.');
    }

    public static function money(int $minor): string
    {
        return ($minor < 0 ? '-' : '').'R '.number_format(abs($minor) / 100, 2, '.', ' ');
    }
}
