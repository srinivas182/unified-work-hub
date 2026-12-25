<?php

declare(strict_types=1);

namespace App\Modules\Stock\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Purchasing\Contracts\StockPurchasing;
use App\Modules\Stock\Events\StockChanged;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\Level;
use App\Modules\Stock\Models\Location;
use App\Modules\Stock\Models\Reorder;
use App\Modules\Stock\Notifications\StockNews;
use App\Modules\Stock\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reorders (Sprint 40B, ADR-0113). After every stock change, each item is
 * checked against its company-wide level and each place's own level. Low
 * opens a reorder (buy it, or fill a van from the store) and tells the right
 * people once; back above the level closes it. Buying turns reorders into
 * purchase requests for each preferred supplier, through the usual approvals.
 */
final readonly class Reorders
{
    public function __construct(
        private StockAccess $access,
        private StockPurchasing $purchasing,
        private People $people,
        private Organisations $organisations,
        private AuditTrail $audit,
    ) {}

    /** Listener: stock changed for these items. */
    public function changed(StockChanged $event): void
    {
        $this->check($event->companyId, $event->itemIds);
    }

    /**
     * Opens, updates and closes reorders for these items. Returns how many opened.
     *
     * @param  list<string>  $itemIds
     */
    public function check(string $companyId, array $itemIds): int
    {
        $items = Item::query()->where('company_id', $companyId)->whereIn('id', $itemIds)->get()->keyBy('id');
        $levels = Level::query()->whereIn('item_id', $items->modelKeys())->get()->groupBy('item_id');
        $places = Location::query()->where('company_id', $companyId)->get()->keyBy('id');
        $live = Reorder::query()->whereIn('item_id', $items->modelKeys())->whereNull('closed_at')->get()
            ->keyBy(fn (Reorder $r): string => $r->item_id.'|'.($r->location_id ?? ''));
        $opened = [];

        DB::transaction(function () use ($items, $levels, $places, $live, &$opened): void {
            foreach ($items as $item) {
                $mine = $levels[$item->id] ?? collect();
                $total = (int) $mine->sum('on_hand_milli');
                $rules = [];
                if ($item->reorder_level_milli !== null && ! $item->archived) {
                    $rules[''] = ['low' => $total <= $item->reorder_level_milli, 'on_hand' => $total, 'kind' => 'buy',
                        'suggest' => self::topUp($total, $item->reorder_level_milli, $item->reorder_to_milli)];
                }
                foreach ($mine as $level) {
                    /** @var Level $level */
                    $place = $places[$level->location_id] ?? null;
                    if ($level->min_milli !== null && $place instanceof Location && ! $place->archived && ! $item->archived) {
                        $rules[$level->location_id] = ['low' => $level->on_hand_milli <= $level->min_milli, 'on_hand' => $level->on_hand_milli,
                            'kind' => $place->kind === 'store' ? 'buy' : 'fill', 'suggest' => self::topUp($level->on_hand_milli, $level->min_milli, $level->max_milli)];
                    }
                }
                // Reorders whose rule went away (level cleared, item put away) close too.
                foreach ($live as $key => $r) {
                    if ($r->item_id === $item->id && ! array_key_exists((string) ($r->location_id ?? ''), $rules)) {
                        $this->close($r, 'closed');
                    }
                }
                foreach ($rules as $locationKey => $rule) {
                    $existing = $live->get($item->id.'|'.$locationKey);
                    if ($rule['low'] && $existing === null) {
                        $opened[] = Reorder::query()->create(['company_id' => $item->company_id, 'item_id' => $item->id, 'location_id' => $locationKey === '' ? null : $locationKey,
                            'kind' => $rule['kind'], 'state' => 'open', 'on_hand_milli' => $rule['on_hand'], 'suggested_milli' => $rule['suggest'], 'raised_at' => Carbon::now()]);
                    } elseif ($rule['low'] && $existing instanceof Reorder && $existing->state === 'open') {
                        $existing->fill(['on_hand_milli' => $rule['on_hand'], 'suggested_milli' => $rule['suggest']])->save();
                    } elseif (! $rule['low'] && $existing instanceof Reorder) {
                        $this->close($existing, 'closed');
                    }
                }
            }
        });

        if ($opened !== []) {
            $this->tell($opened, $items->all(), $places->all());
        }

        return count($opened);
    }

    /**
     * What's waiting: things to buy, grouped by supplier, and vans or sites to fill from the store.
     *
     * @return array{buy: list<array<string, mixed>>, fill: list<array<string, mixed>>, requested: list<array<string, mixed>>}
     */
    public function list(string $companyId): array
    {
        $this->access->assertSee($companyId);
        $rows = Reorder::query()->where('company_id', $companyId)->whereIn('state', Reorder::LIVE)->orderBy('raised_at')->get();
        $items = Item::query()->whereIn('id', $rows->pluck('item_id'))->get()->keyBy('id');
        $places = Location::query()->where('company_id', $companyId)->get()->keyBy('id');
        $store = $this->receivingPlace($companyId);
        $inStore = $store !== null ? Level::query()->where('location_id', $store->id)->whereIn('item_id', $items->modelKeys())->pluck('on_hand_milli', 'item_id') : collect();
        $suppliers = $this->purchasing->supplierNames(array_values(array_filter($items->pluck('supplier_id')->all(), 'is_string')));

        $buy = [];
        $fill = [];
        $requested = [];
        foreach ($rows as $r) {
            $item = $items[$r->item_id] ?? null;
            if (! $item instanceof Item) {
                continue;
            }
            $row = ['id' => $r->id, 'kind' => $r->kind, 'state' => $r->state, 'item_id' => $item->id, 'sku' => $item->sku, 'name' => $item->name, 'unit' => $item->unit,
                'place' => $r->location_id !== null ? ($places[$r->location_id]->name ?? null) : null, 'location_id' => $r->location_id,
                'on_hand_milli' => $r->on_hand_milli, 'suggested_milli' => $r->suggested_milli, 'cost_minor' => $item->cost_minor,
                'supplier_id' => $item->supplier_id, 'supplier' => $item->supplier_id !== null ? ($suppliers[$item->supplier_id] ?? $item->supplier_name) : $item->supplier_name,
                'in_store_milli' => (int) ($inStore[$item->id] ?? 0), 'request_id' => $r->request_id, 'request_number' => $r->request_number, 'raised_at' => $r->raised_at->toIso8601String()];
            if ($r->state === 'requested') {
                $requested[] = $row;
            } elseif ($r->kind === 'fill') {
                $fill[] = $row;
            } else {
                $buy[] = $row;
            }
        }

        return ['buy' => $buy, 'fill' => $fill, 'requested' => $requested, 'from_place' => $store !== null ? ['id' => $store->id, 'name' => $store->name] : null];
    }

    /**
     * Turns reorders into purchase requests: one for each preferred supplier
     * (and one for items with none), at the quantities chosen.
     *
     * @param  list<array{reorder_id: string, quantity_milli: int}>  $lines
     * @return list<array{id: string, number: string, status: string, total_minor: int, supplier: string|null, lines: int}>
     */
    public function request(string $companyId, array $lines, bool $send): array
    {
        if (! $this->access->can(Permissions::MANAGE, $companyId) && ! $this->access->can(Permissions::MOVE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t reorder stock for this company.');
        }
        $chosen = Reorder::query()->where('company_id', $companyId)->where('state', 'open')->where('kind', 'buy')->whereIn('id', array_column($lines, 'reorder_id'))->get()->keyBy('id');
        if ($chosen->count() !== count(array_unique(array_column($lines, 'reorder_id')))) {
            throw new ProblemException(409, 'conflict', 'Already handled', 'Some of these have been reordered or are back in stock. Refresh and try again.');
        }
        $items = Item::query()->whereIn('id', $chosen->pluck('item_id'))->get()->keyBy('id');
        $groups = [];
        foreach ($lines as $l) {
            if ($l['quantity_milli'] <= 0) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Quantities must be more than nothing.', ['errors' => ['lines' => ['Quantities must be more than nothing.']]]);
            }
            $r = $chosen[$l['reorder_id']];
            $item = $items[$r->item_id];
            $groups[$item->supplier_id ?? ''][] = [$r, $item, $l['quantity_milli']];
        }
        $suppliers = $this->purchasing->supplierNames(array_values(array_filter(array_keys($groups), fn (string $k): bool => $k !== '')));

        $out = [];
        foreach ($groups as $supplierId => $group) {
            $names = array_map(fn (array $g): string => $g[1]->name, $group);
            $title = count($group) === 1 ? "Restock: {$names[0]}" : 'Restock: '.count($group).' items'.($supplierId !== '' ? ' from '.($suppliers[$supplierId] ?? 'the supplier') : '');
            $request = $this->purchasing->askToBuy($companyId, $supplierId === '' ? null : $supplierId, $title, 'Running low in stock: '.implode(', ', $names).'.',
                array_map(fn (array $g): array => ['stock_item_id' => $g[1]->id, 'description' => "{$g[1]->name} ({$g[1]->sku})", 'quantity_milli' => $g[2],
                    'unit' => $g[1]->unit, 'unit_price_minor' => $g[1]->cost_minor], $group), $send);
            foreach ($group as [$r]) {
                /** @var Reorder $r */
                $r->fill(['state' => 'requested', 'request_id' => $request['id'], 'request_number' => $request['number']])->save();
            }
            $this->audit->record('stock.reorder.requested', 'purchase_request', $request['id'], $companyId, ['after' => ['number' => $request['number'], 'items' => count($group)]]);
            $out[] = [...$request, 'supplier' => $supplierId !== '' ? ($suppliers[$supplierId] ?? null) : null, 'lines' => count($group)];
        }

        return $out;
    }

    /** "Not now": hides a reorder until the stock goes back up and drops again. */
    public function dismiss(string $reorderId): void
    {
        $r = Reorder::query()->find($reorderId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That reorder isn’t there any more.');
        $this->access->assert(Permissions::MANAGE, $r->company_id, 'You can’t change reorders for this company.');
        $r->fill(['state' => 'dismissed', 'closed_by' => $this->access->userId()])->save();
        $this->audit->record('stock.reorder.dismissed', 'stock_item', $r->item_id, $r->company_id, ['after' => ['kind' => $r->kind]]);
    }

    /** Where purchase-order deliveries go: the place marked for it, else the first store. */
    public function receivingPlace(string $companyId): ?Location
    {
        return Location::query()->where('company_id', $companyId)->where('archived', false)
            ->orderByDesc('receives_deliveries')->orderByRaw("kind = 'store' desc")->orderBy('created_at')->first();
    }

    /** How much to order to get back up: to the fill level, or twice the reorder level; whole units. */
    public static function topUp(int $onHand, int $level, ?int $fillTo): int
    {
        $target = $fillTo ?? max($level * 2, $level + 1000);
        $need = max(1000, $target - $onHand);

        return (int) (ceil($need / 1000) * 1000);
    }

    private function close(Reorder $r, string $state): void
    {
        $r->fill(['state' => $r->state === 'dismissed' ? 'dismissed' : $state, 'closed_at' => Carbon::now()])->save();
    }

    /**
     * One notification per person for this check: buyers hear what to buy, a van's holder hears it needs filling.
     *
     * @param  list<Reorder>  $opened
     * @param  array<string, Item>  $items
     * @param  array<string, Location>  $places
     */
    private function tell(array $opened, array $items, array $places): void
    {
        $companyId = $opened[0]->company_id;
        $buyers = array_values(array_unique([...$this->people->withRole('company_owner', $companyId), ...$this->people->withRole('company_admin', $companyId)]));
        $toBuy = array_values(array_filter($opened, fn (Reorder $r): bool => $r->kind === 'buy'));
        if ($toBuy !== [] && $buyers !== []) {
            $names = array_map(fn (Reorder $r): string => $items[$r->item_id]->name, $toBuy);
            $this->people->notify($buyers, (new StockNews('buy', $names, null, $this->url($companyId)))->withBrand($this->organisations->mailBrand($companyId)));
        }
        $byPlace = [];
        foreach ($opened as $r) {
            if ($r->kind === 'fill' && $r->location_id !== null) {
                $byPlace[$r->location_id][] = $items[$r->item_id]->name;
            }
        }
        foreach ($byPlace as $placeId => $names) {
            $place = $places[$placeId] ?? null;
            $who = $place?->holder_id !== null ? [$place->holder_id] : $buyers;
            if ($who !== []) {
                $this->people->notify($who, (new StockNews('fill', $names, $place?->name, $this->url($companyId)))->withBrand($this->organisations->mailBrand($companyId)));
            }
        }
    }

    private function url(string $companyId): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/stock?view=reorder';
    }
}
