<?php

declare(strict_types=1);

namespace App\Modules\Stock\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Purchasing\Contracts\StockPurchasing;
use App\Modules\Purchasing\Events\GoodsReceived;
use App\Modules\Stock\Events\StockChanged;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\Movement;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Deliveries on a purchase order go straight into stock (Sprint 40B,
 * ADR-0113): lines that name a stock item are received into the delivery
 * place at the order's price. Once per delivery; a problem here never stops
 * the delivery being recorded in Purchasing.
 */
final readonly class Deliveries
{
    public function __construct(private StockPurchasing $purchasing, private StockLedger $ledger, private Reorders $reorders, private StockAccess $access, private AuditTrail $audit) {}

    public function received(GoodsReceived $event): void
    {
        try {
            $this->receive($event);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function receive(GoodsReceived $event): void
    {
        $lines = $this->purchasing->receivedStock($event->receiptId);
        if ($lines === [] || Movement::query()->where('company_id', $event->companyId)->where('receipt_id', $event->receiptId)->exists()) {
            return;
        }
        $place = $this->reorders->receivingPlace($event->companyId);
        $items = Item::query()->where('company_id', $event->companyId)->whereIn('id', array_column($lines, 'stock_item_id'))->get()->keyBy('id');
        if ($place === null || $items->isEmpty()) {
            return;
        }
        $value = DB::transaction(function () use ($lines, $items, $place, $event): int {
            $value = 0;
            foreach ($lines as $l) {
                $item = $items->get($l['stock_item_id']);
                if ($item instanceof Item) {
                    $value += $this->ledger->post($item, $place->id, 'received', $l['quantity_milli'], $l['unit_cost_minor'],
                        ['order_id' => $event->orderId, 'receipt_id' => $event->receiptId], 'Purchase order delivery', $this->access->userIdOrNull())->value_minor;
                }
            }

            return $value;
        });
        $this->audit->record('stock.received', 'stock_location', $place->id, $event->companyId, ['after' => ['place' => $place->name, 'lines' => count($lines), 'value_minor' => $value, 'receipt_id' => $event->receiptId]]);
        StockChanged::dispatch($event->groupId, $event->companyId, array_values(array_unique(array_filter(array_column($lines, 'stock_item_id'), fn (string $id): bool => $items->has($id)))));
    }
}
