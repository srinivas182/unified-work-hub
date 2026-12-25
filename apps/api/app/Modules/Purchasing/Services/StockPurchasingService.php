<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Contracts\StockPurchasing;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\ReceiptLine;
use App\Modules\Purchasing\Models\Supplier;

/** Buying stock for the Stock module (Sprint 40B, ADR-0113). */
final readonly class StockPurchasingService implements StockPurchasing
{
    public function __construct(private PurchaseRequests $requests) {}

    public function askToBuy(string $companyId, ?string $supplierId, string $title, string $reason, array $lines, bool $send): array
    {
        $r = $this->requests->create($companyId, [
            'title' => mb_substr($title, 0, 160), 'reason' => $reason, 'supplier_id' => $supplierId, 'prices_include_vat' => false,
            'lines' => array_map(static fn (array $l): array => ['description' => $l['description'], 'quantity_milli' => $l['quantity_milli'], 'unit' => $l['unit'],
                'unit_price_minor' => $l['unit_price_minor'], 'vat_code' => 'standard', 'stock_item_id' => $l['stock_item_id']], $lines),
        ], $send);

        return ['id' => (string) $r['id'], 'number' => (string) $r['number'], 'status' => (string) $r['status'], 'total_minor' => (int) $r['totals']['total_minor']];
    }

    public function receivedStock(string $receiptId): array
    {
        $out = [];
        $lines = ReceiptLine::query()->where('receipt_id', $receiptId)->where('quantity_milli', '>', 0)->get();
        $orderLines = PurchaseOrderLine::query()->whereIn('id', $lines->pluck('order_line_id'))->whereNotNull('stock_item_id')->get()->keyBy('id');
        foreach ($lines as $l) {
            $ol = $orderLines->get($l->order_line_id);
            if ($ol instanceof PurchaseOrderLine && $ol->stock_item_id !== null) {
                $out[] = ['stock_item_id' => $ol->stock_item_id, 'quantity_milli' => $l->quantity_milli,
                    'unit_cost_minor' => $ol->quantity_milli > 0 ? (int) round($ol->net_minor * 1000 / $ol->quantity_milli) : 0];
            }
        }

        return $out;
    }

    public function supplierNames(array $supplierIds): array
    {
        return $supplierIds === [] ? [] : Supplier::query()->whereIn('id', array_values(array_unique($supplierIds)))->pluck('name', 'id')->map(fn ($n): string => (string) $n)->all();
    }
}
