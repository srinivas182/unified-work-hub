<?php

declare(strict_types=1);

namespace App\Modules\Stock\Services;

use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\Level;
use App\Modules\Stock\Models\Movement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

/**
 * The only place stock changes (ADR-0112). Every change is a movement row
 * and an update to that place's level, under a row lock, so two people using
 * the last part at the same moment both count. Call it inside a transaction.
 *
 * Costing is weighted average: stock received at a new price moves the
 * item's cost each; stock going out is valued at that cost.
 */
final readonly class StockLedger
{
    /**
     * @param  int  $quantityMilli  signed: + into the place, − out of it
     * @param  int|null  $unitCostMinor  for stock coming in at a known price (received, returned); otherwise the item's cost
     * @param  array{job_id?: string|null, order_id?: string|null, receipt_id?: string|null, pair_id?: string|null, client_ref?: string|null}  $refs
     */
    public function post(Item $item, string $locationId, string $kind, int $quantityMilli, ?int $unitCostMinor, array $refs, ?string $reason, ?string $userId, ?Carbon $at = null): Movement
    {
        if (! in_array($kind, Movement::KINDS, true)) {
            throw new LogicException("Unknown stock movement \"{$kind}\".");
        }
        if ($quantityMilli === 0) {
            throw new LogicException('A stock movement needs a quantity.');
        }

        $level = Level::query()->where('item_id', $item->id)->where('location_id', $locationId)->lockForUpdate()->first();
        if ($level === null) {
            Level::query()->insertOrIgnore([['id' => (string) Str::uuid7(), 'group_id' => $item->group_id, 'company_id' => $item->company_id,
                'item_id' => $item->id, 'location_id' => $locationId, 'on_hand_milli' => 0, 'created_at' => now(), 'updated_at' => now()]]);
            $level = Level::query()->where('item_id', $item->id)->where('location_id', $locationId)->lockForUpdate()->firstOrFail();
        }

        $cost = $item->cost_minor;
        if ($quantityMilli > 0 && $unitCostMinor !== null && $kind === 'received') {
            $cost = $this->averageIn($item, $quantityMilli, $unitCostMinor);
        } elseif ($unitCostMinor !== null && $quantityMilli > 0) {
            $cost = $unitCostMinor;
        }

        $level->on_hand_milli += $quantityMilli;
        if ($kind === 'counted') {
            $level->counted_at = Carbon::now();
        }
        $level->save();

        return Movement::query()->create([
            'company_id' => $item->company_id, 'item_id' => $item->id, 'location_id' => $locationId, 'kind' => $kind,
            'quantity_milli' => $quantityMilli, 'unit_cost_minor' => $cost, 'value_minor' => self::value($quantityMilli, $cost),
            'on_hand_after_milli' => $level->on_hand_milli, 'job_id' => $refs['job_id'] ?? null, 'order_id' => $refs['order_id'] ?? null,
            'receipt_id' => $refs['receipt_id'] ?? null, 'pair_id' => $refs['pair_id'] ?? null, 'client_ref' => $refs['client_ref'] ?? null,
            'reason' => $reason !== null ? mb_substr($reason, 0, 200) : null, 'by_user' => $userId, 'occurred_at' => $at ?? Carbon::now(),
        ]);
    }

    /** Value of a quantity in thousandths at a cost each, rounded to the cent. */
    public static function value(int $quantityMilli, int $unitCostMinor): int
    {
        return (int) round($quantityMilli * $unitCostMinor / 1000);
    }

    /**
     * The item's new average cost once this arrives: what's on hand (never
     * less than nothing) at the old cost plus the delivery at its price.
     */
    private function averageIn(Item $item, int $quantityMilli, int $unitCostMinor): int
    {
        $locked = Item::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
        $onHand = max(0, (int) Level::query()->where('item_id', $item->id)->sum('on_hand_milli'));
        $average = $onHand + $quantityMilli > 0
            ? (int) round(($onHand * $locked->cost_minor + $quantityMilli * $unitCostMinor) / ($onHand + $quantityMilli))
            : $unitCostMinor;
        $locked->cost_minor = $average;
        $locked->save();
        $item->cost_minor = $average;

        return $unitCostMinor;
    }
}
