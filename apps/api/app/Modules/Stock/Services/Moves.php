<?php

declare(strict_types=1);

namespace App\Modules\Stock\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Stock\Events\StockChanged;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\Level;
use App\Modules\Stock\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Receiving, moving, correcting and counting stock (Sprint 40A, ADR-0112).
 * Each is one transaction of movements through the ledger, one audit entry,
 * and a StockChanged event so reorder checks run.
 */
final readonly class Moves
{
    public function __construct(private Catalogue $catalogue, private StockLedger $ledger, private StockAccess $access, private AuditTrail $audit) {}

    /**
     * Stock arriving without a purchase order (a counter sale, a return to store).
     *
     * @param  list<array{item_id: string, quantity_milli: int, unit_cost_minor?: int|null}>  $lines
     * @return array{moved: int, value_minor: int}
     */
    public function receive(string $companyId, string $locationId, array $lines, ?string $note): array
    {
        $this->access->assert(Permissions::MOVE, $companyId, 'You can’t receive stock for this company.');
        $place = $this->catalogue->location($locationId, $companyId);
        $items = $this->items($companyId, array_column($lines, 'item_id'));

        $value = DB::transaction(function () use ($lines, $items, $place, $note): int {
            $value = 0;
            foreach ($lines as $l) {
                $this->positive($l['quantity_milli']);
                $m = $this->ledger->post($items[$l['item_id']], $place->id, 'received', $l['quantity_milli'], $l['unit_cost_minor'] ?? null, [], $note, $this->access->userId());
                $value += $m->value_minor;
            }

            return $value;
        });
        $this->audit->record('stock.received', 'stock_location', $place->id, $companyId, ['after' => ['place' => $place->name, 'lines' => count($lines), 'value_minor' => $value, 'note' => $note]]);
        StockChanged::dispatch($place->group_id, $companyId, array_keys($items));

        return ['moved' => count($lines), 'value_minor' => $value];
    }

    /**
     * Moving stock from one place to another: filling a van from the store.
     *
     * @param  list<array{item_id: string, quantity_milli: int}>  $lines
     * @return array{moved: int}
     */
    public function move(string $companyId, string $fromId, string $toId, array $lines, ?string $note): array
    {
        $this->access->assert(Permissions::MOVE, $companyId, 'You can’t move stock in this company.');
        if ($fromId === $toId) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose two different places.', ['errors' => ['to_location_id' => ['Choose two different places.']]]);
        }
        $from = $this->catalogue->location($fromId, $companyId);
        $to = $this->catalogue->location($toId, $companyId);
        $items = $this->items($companyId, array_column($lines, 'item_id'));

        DB::transaction(function () use ($lines, $items, $from, $to, $note): void {
            foreach ($lines as $l) {
                $this->positive($l['quantity_milli']);
                $pair = (string) Str::uuid7();
                $item = $items[$l['item_id']];
                $this->ledger->post($item, $from->id, 'moved_out', -$l['quantity_milli'], null, ['pair_id' => $pair], $note ?? "To {$to->name}", $this->access->userId());
                $this->ledger->post($item, $to->id, 'moved_in', $l['quantity_milli'], null, ['pair_id' => $pair], $note ?? "From {$from->name}", $this->access->userId());
            }
        });
        $this->audit->record('stock.moved', 'stock_location', $from->id, $companyId, ['after' => ['from' => $from->name, 'to' => $to->name, 'lines' => count($lines)]]);
        StockChanged::dispatch($from->group_id, $companyId, array_keys($items));

        return ['moved' => count($lines)];
    }

    /**
     * Putting one place's stock right: damaged, lost, found. Always with a reason.
     *
     * @return array<string, mixed>
     */
    public function adjust(string $itemId, string $locationId, int $onHandMilli, string $reason): array
    {
        $item = $this->catalogue->item($itemId);
        $this->access->assert(Permissions::MANAGE, $item->company_id, 'You can’t correct stock for this company.');
        $place = $this->catalogue->location($locationId, $item->company_id);
        $difference = DB::transaction(function () use ($item, $place, $onHandMilli, $reason): int {
            $now = (int) (Level::query()->where('item_id', $item->id)->where('location_id', $place->id)->lockForUpdate()->value('on_hand_milli') ?? 0);
            $difference = $onHandMilli - $now;
            if ($difference !== 0) {
                $this->ledger->post($item, $place->id, 'adjusted', $difference, null, [], $reason, $this->access->userId());
            }

            return $difference;
        });
        if ($difference !== 0) {
            $this->audit->record('stock.adjusted', 'stock_item', $item->id, $item->company_id, ['after' => ['place' => $place->name, 'difference_milli' => $difference, 'on_hand_milli' => $onHandMilli, 'reason' => $reason]]);
            StockChanged::dispatch($item->group_id, $item->company_id, [$item->id]);
        }

        return $this->catalogue->show($item->id);
    }

    /**
     * A stock count for one place: what was counted replaces what the books say,
     * and each difference is recorded (and valued) as a counted movement.
     *
     * @param  list<array{item_id: string, counted_milli: int}>  $lines
     * @return array{counted: int, differences: list<array{item_id: string, name: string, was_milli: int, counted_milli: int, difference_milli: int, value_minor: int}>, value_minor: int}
     */
    public function count(string $companyId, string $locationId, array $lines): array
    {
        $this->access->assert(Permissions::MOVE, $companyId, 'You can’t count stock in this company.');
        $place = $this->catalogue->location($locationId, $companyId);
        $items = $this->items($companyId, array_column($lines, 'item_id'));

        $differences = DB::transaction(function () use ($lines, $items, $place): array {
            $out = [];
            foreach ($lines as $l) {
                if ($l['counted_milli'] < 0) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', 'A count can’t be less than nothing.', ['errors' => ['lines' => ['A count can’t be less than nothing.']]]);
                }
                $item = $items[$l['item_id']];
                $was = (int) (Level::query()->where('item_id', $item->id)->where('location_id', $place->id)->lockForUpdate()->value('on_hand_milli') ?? 0);
                $difference = $l['counted_milli'] - $was;
                if ($difference !== 0) {
                    $m = $this->ledger->post($item, $place->id, 'counted', $difference, null, [], 'Stock count', $this->access->userId());
                    $out[] = ['item_id' => $item->id, 'name' => $item->name, 'was_milli' => $was, 'counted_milli' => $l['counted_milli'], 'difference_milli' => $difference, 'value_minor' => $m->value_minor];
                } else {
                    Level::query()->where('item_id', $item->id)->where('location_id', $place->id)->update(['counted_at' => now()]);
                }
            }

            return $out;
        });
        $value = array_sum(array_column($differences, 'value_minor'));
        $this->audit->record('stock.counted', 'stock_location', $place->id, $companyId, ['after' => ['place' => $place->name, 'counted' => count($lines), 'differences' => count($differences), 'value_minor' => $value]]);
        StockChanged::dispatch($place->group_id, $companyId, array_keys($items));

        return ['counted' => count($lines), 'differences' => $differences, 'value_minor' => $value];
    }

    /**
     * The company's items on these lines, keyed by id; refuses ones from elsewhere or put away.
     *
     * @param  list<string>  $ids
     * @return array<string, Item>
     */
    public function items(string $companyId, array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add at least one item.', ['errors' => ['lines' => ['Add at least one item.']]]);
        }
        $items = Item::query()->where('company_id', $companyId)->where('archived', false)->whereIn('id', $ids)->get()->keyBy('id')->all();
        if (count($items) !== count($ids)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Some items aren’t in this company’s stock.', ['errors' => ['lines' => ['Some items aren’t in this company’s stock.']]]);
        }

        return $items;
    }

    private function positive(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Quantities must be more than nothing.', ['errors' => ['lines' => ['Quantities must be more than nothing.']]]);
        }
    }
}
