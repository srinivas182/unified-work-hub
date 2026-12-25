<?php

declare(strict_types=1);

namespace App\Modules\Stock\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Stock\Events\StockChanged;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\Level;
use App\Modules\Stock\Models\Location;
use App\Modules\Stock\Models\Movement;
use App\Modules\Stock\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Items and places (Sprint 40A, ADR-0112): what the company keeps, where,
 * how many, what it's worth, and what's running low.
 */
final readonly class Catalogue
{
    public function __construct(private StockAccess $access, private People $people, private AuditTrail $audit) {}

    /**
     * Items with their totals, value and whether they're low; optionally one place's stock, a search, or only low items.
     *
     * @return array{items: list<array<string, mixed>>, summary: array{items: int, value_minor: int, low: int, below_zero: int}}
     */
    public function list(string $companyId, ?string $search, ?string $locationId, bool $lowOnly, bool $archived = false): array
    {
        $this->access->assertSee($companyId);
        $items = Item::query()->where('company_id', $companyId)->where('archived', $archived)
            ->when($search !== null && trim($search) !== '', function ($q) use ($search): void {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim((string) $search)).'%';
                $q->where(fn ($w) => $w->where('name', 'ilike', $term)->orWhere('sku', 'ilike', $term)->orWhere('barcode', 'ilike', $term)->orWhere('category', 'ilike', $term));
            })
            ->orderBy('name')->limit(500)->get();
        $levels = Level::query()->whereIn('item_id', $items->modelKeys())->get()->groupBy('item_id');

        $rows = [];
        $summary = ['items' => 0, 'value_minor' => 0, 'low' => 0, 'below_zero' => 0];
        foreach ($items as $item) {
            /** @var Collection<int, Level> $mine */
            $mine = $levels[$item->id] ?? new Collection;
            $row = $this->row($item, $mine, $locationId);
            $summary['items']++;
            $summary['value_minor'] += (int) $row['value_minor'];
            $summary['low'] += $row['low'] ? 1 : 0;
            $summary['below_zero'] += $row['below_zero'] ? 1 : 0;
            if ($lowOnly && ! $row['low']) {
                continue;
            }
            if ($locationId !== null && ! $mine->contains('location_id', $locationId)) {
                continue;
            }
            $rows[] = $row;
        }

        return ['items' => $rows, 'summary' => $summary];
    }

    /** @return array<string, mixed> */
    public function show(string $itemId): array
    {
        $item = $this->item($itemId);
        $levels = Level::query()->where('item_id', $item->id)->get();
        $places = Location::query()->where('company_id', $item->company_id)->get()->keyBy('id');
        $moves = Movement::query()->where('item_id', $item->id)->orderByDesc('occurred_at')->orderByDesc('seq')->limit(50)->get();
        $names = $this->people->names(array_values(array_unique(array_filter($moves->pluck('by_user')->all(), 'is_string'))));

        return [...$this->row($item, $levels, null),
            'places' => $places->filter(fn (Location $l): bool => ! $l->archived || $levels->contains('location_id', $l->id))->map(function (Location $l) use ($levels): array {
                /** @var Level|null $level */
                $level = $levels->firstWhere('location_id', $l->id);

                return ['location_id' => $l->id, 'name' => $l->name, 'kind' => $l->kind, 'on_hand_milli' => $level !== null ? $level->on_hand_milli : 0,
                    'min_milli' => $level?->min_milli, 'max_milli' => $level?->max_milli, 'counted_at' => $level?->counted_at?->toIso8601String(),
                    'low' => $level !== null && $level->min_milli !== null && $level->on_hand_milli <= $level->min_milli];
            })->sortBy('name')->values()->all(),
            'movements' => $moves->map(fn (Movement $m): array => [
                'id' => $m->id, 'kind' => $m->kind, 'location' => $places[$m->location_id]->name ?? '—', 'quantity_milli' => $m->quantity_milli,
                'value_minor' => $m->value_minor, 'on_hand_after_milli' => $m->on_hand_after_milli, 'job_id' => $m->job_id, 'order_id' => $m->order_id,
                'reason' => $m->reason, 'by' => $m->by_user !== null ? ($names[$m->by_user] ?? 'Someone') : 'Automatically', 'at' => $m->occurred_at->toIso8601String(),
            ])->all(),
            'can_manage' => $this->access->can(Permissions::MANAGE, $item->company_id),
            'can_move' => $this->access->can(Permissions::MOVE, $item->company_id),
        ];
    }

    /**
     * Find by barcode or code, for the phone's scanner and the quick search.
     *
     * @return array<string, mixed>|null
     */
    public function lookup(string $companyId, string $code): ?array
    {
        $this->access->assertSee($companyId);
        $code = trim($code);
        $item = Item::query()->where('company_id', $companyId)->where('archived', false)
            ->where(fn ($q) => $q->where('barcode', $code)->orWhereRaw('lower(sku) = lower(?)', [$code]))->first();

        return $item === null ? null : $this->row($item, Level::query()->where('item_id', $item->id)->get(), null);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(string $companyId, array $data): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t add stock items for this company.');
        $this->assertUnique($companyId, (string) $data['sku'], $data['barcode'] ?? null, null);
        $item = Item::query()->create([...$this->fields($data), 'company_id' => $companyId, 'created_by' => $this->access->userId(), 'updated_by' => $this->access->userId()]);
        $this->audit->record('stock.item.created', 'stock_item', $item->id, $companyId, ['after' => ['sku' => $item->sku, 'name' => $item->name]]);

        return $this->show($item->id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(string $itemId, array $data): array
    {
        $item = $this->item($itemId);
        $this->access->assert(Permissions::MANAGE, $item->company_id, 'You can’t change stock items for this company.');
        unset($data['cost_minor']); // the cost moves with deliveries (average cost), not by hand
        if (array_key_exists('sku', $data) || array_key_exists('barcode', $data)) {
            $this->assertUnique($item->company_id, (string) ($data['sku'] ?? $item->sku), array_key_exists('barcode', $data) ? $data['barcode'] : $item->barcode, $item->id);
        }
        $before = $item->only(array_keys($this->fields($data)));
        $item->fill([...$this->fields($data), 'updated_by' => $this->access->userId()]);
        $changed = $item->getDirty();
        unset($changed['updated_by']);
        $item->save();
        if ($changed !== []) {
            $action = array_key_exists('archived', $changed) ? ($item->archived ? 'stock.item.archived' : 'stock.item.restored') : 'stock.item.changed';
            $this->audit->record($action, 'stock_item', $item->id, $item->company_id, ['before' => array_intersect_key($before, $changed), 'after' => $changed]);
            if (array_intersect_key($changed, array_flip(['reorder_level_milli', 'reorder_to_milli', 'archived'])) !== []) {
                StockChanged::dispatch($item->group_id, $item->company_id, [$item->id]);
            }
        }

        return $this->show($item->id);
    }

    /**
     * A place's own reorder levels for an item: the van float, or the store's minimum.
     *
     * @return array<string, mixed>
     */
    public function setLevel(string $itemId, string $locationId, ?int $min, ?int $max): array
    {
        $item = $this->item($itemId);
        $this->access->assert(Permissions::MANAGE, $item->company_id, 'You can’t set reorder levels for this company.');
        $place = $this->location($locationId, $item->company_id);
        if ($min !== null && $max !== null && $max < $min) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Fill up to should be at least the reorder level.', ['errors' => ['max_milli' => ['Fill up to should be at least the reorder level.']]]);
        }
        DB::transaction(function () use ($item, $place, $min, $max): void {
            $level = Level::query()->firstOrCreate(['item_id' => $item->id, 'location_id' => $place->id], ['company_id' => $item->company_id, 'on_hand_milli' => 0]);
            $before = ['min_milli' => $level->min_milli, 'max_milli' => $level->max_milli];
            $level->fill(['min_milli' => $min, 'max_milli' => $max])->save();
            $this->audit->record('stock.levels.changed', 'stock_item', $item->id, $item->company_id, ['before' => $before, 'after' => ['location' => $place->name, 'min_milli' => $min, 'max_milli' => $max]]);
        });
        StockChanged::dispatch($item->group_id, $item->company_id, [$item->id]);

        return $this->show($item->id);
    }

    /** @return list<array<string, mixed>> */
    public function locations(string $companyId, bool $withArchived = false): array
    {
        $this->access->assertSee($companyId);
        $places = Location::query()->where('company_id', $companyId)->when(! $withArchived, fn ($q) => $q->where('archived', false))->orderBy('kind')->orderBy('name')->get();
        $totals = Level::query()->where('stock_levels.company_id', $companyId)->whereIn('stock_levels.location_id', $places->modelKeys())
            ->join('stock_items', 'stock_items.id', '=', 'stock_levels.item_id')
            ->groupBy('stock_levels.location_id')
            ->selectRaw('stock_levels.location_id, count(*) filter (where stock_levels.on_hand_milli <> 0) as lines, coalesce(sum(round(stock_levels.on_hand_milli * stock_items.cost_minor / 1000.0)), 0) as value_minor, count(*) filter (where stock_levels.min_milli is not null and stock_levels.on_hand_milli <= stock_levels.min_milli) as low')
            ->get()->keyBy('location_id');
        $names = $this->people->names(array_values(array_unique(array_filter($places->pluck('holder_id')->all(), 'is_string'))));

        return array_values($places->map(fn (Location $l): array => ['id' => $l->id, 'name' => $l->name, 'kind' => $l->kind, 'holder_id' => $l->holder_id, 'receives_deliveries' => $l->receives_deliveries,
            'holder' => $l->holder_id !== null ? ($names[$l->holder_id] ?? null) : null, 'archived' => $l->archived,
            'lines' => (int) ($totals[$l->id]->lines ?? 0), 'value_minor' => (int) ($totals[$l->id]->value_minor ?? 0), 'low' => (int) ($totals[$l->id]->low ?? 0)])->all());
    }

    /**
     * @param  array{name: string, kind: string, holder_id?: string|null}  $data
     * @return array<string, mixed>
     */
    public function addLocation(string $companyId, array $data): array
    {
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t add places for stock in this company.');
        $name = trim($data['name']);
        if (Location::query()->where('company_id', $companyId)->whereRaw('lower(name) = lower(?)', [$name])->exists()) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'There’s already a place with that name.', ['errors' => ['name' => ['There’s already a place with that name.']]]);
        }
        $first = $data['kind'] === 'store' && ! Location::query()->where('company_id', $companyId)->where('receives_deliveries', true)->exists();
        $place = Location::query()->create(['company_id' => $companyId, 'name' => $name, 'kind' => $data['kind'], 'holder_id' => $data['holder_id'] ?? null, 'receives_deliveries' => $first]);
        $this->audit->record('stock.location.created', 'stock_location', $place->id, $companyId, ['after' => ['name' => $place->name, 'kind' => $place->kind]]);

        return collect($this->locations($companyId, true))->firstWhere('id', $place->id) ?? [];
    }

    /**
     * @param  array{name?: string, kind?: string, holder_id?: string|null, archived?: bool, receives_deliveries?: bool}  $data
     * @return array<string, mixed>
     */
    public function updateLocation(string $locationId, array $data): array
    {
        $place = Location::query()->find($locationId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That place isn’t there any more.');
        $this->access->assert(Permissions::MANAGE, $place->company_id, 'You can’t change places for stock in this company.');
        if (($data['archived'] ?? false) === true && Level::query()->where('location_id', $place->id)->where('on_hand_milli', '<>', 0)->exists()) {
            throw new ProblemException(422, 'not_empty', 'Still holds stock', 'Move or count the stock out of '.$place->name.' before putting it away.');
        }
        $before = $place->only(['name', 'kind', 'holder_id', 'archived', 'receives_deliveries']);
        DB::transaction(function () use ($place, $data): void {
            if (($data['receives_deliveries'] ?? false) === true) {
                Location::query()->where('company_id', $place->company_id)->whereKeyNot($place->id)->update(['receives_deliveries' => false]);
            }
            $place->fill(array_intersect_key($data, array_flip(['name', 'kind', 'holder_id', 'archived', 'receives_deliveries'])))->save();
        });
        $this->audit->record('stock.location.changed', 'stock_location', $place->id, $place->company_id, ['before' => $before, 'after' => $place->only(['name', 'kind', 'holder_id', 'archived'])]);

        return collect($this->locations($place->company_id, true))->firstWhere('id', $place->id) ?? [];
    }

    public function item(string $itemId): Item
    {
        $item = Item::query()->find($itemId);
        if ($item === null || ! $this->access->canSee($item->company_id)) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That item isn’t there, or you can’t see it.');
        }

        return $item;
    }

    public function location(string $locationId, string $companyId): Location
    {
        $place = Location::query()->where('company_id', $companyId)->find($locationId);
        if ($place === null) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a place from this company.', ['errors' => ['location_id' => ['Choose a place from this company.']]]);
        }

        return $place;
    }

    /**
     * The list row: totals, value, and whether it's low anywhere.
     *
     * @param  Collection<int, Level>  $levels
     * @return array<string, mixed>
     */
    public function row(Item $item, Collection $levels, ?string $locationId): array
    {
        $total = (int) $levels->sum('on_hand_milli');
        $lowPlaces = $levels->filter(fn (Level $l): bool => $l->min_milli !== null && $l->on_hand_milli <= $l->min_milli)->count();
        $lowOverall = $item->reorder_level_milli !== null && $total <= $item->reorder_level_milli;
        $here = $locationId !== null ? $levels->firstWhere('location_id', $locationId) : null;

        return ['id' => $item->id, 'company_id' => $item->company_id, 'sku' => $item->sku, 'name' => $item->name, 'unit' => $item->unit, 'barcode' => $item->barcode,
            'category' => $item->category, 'cost_minor' => $item->cost_minor, 'sell_price_minor' => $item->sell_price_minor,
            'supplier_id' => $item->supplier_id, 'supplier_name' => $item->supplier_name, 'reorder_level_milli' => $item->reorder_level_milli,
            'reorder_to_milli' => $item->reorder_to_milli, 'notes' => $item->notes, 'archived' => $item->archived,
            'on_hand_milli' => $total, 'here_milli' => $here?->on_hand_milli, 'value_minor' => StockLedger::value(max(0, $total), $item->cost_minor),
            'low' => $lowOverall || $lowPlaces > 0, 'low_places' => $lowPlaces, 'below_zero' => $levels->contains(fn (Level $l): bool => $l->on_hand_milli < 0)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fields(array $data): array
    {
        $out = array_intersect_key($data, array_flip(['sku', 'name', 'unit', 'barcode', 'category', 'sell_price_minor', 'supplier_id', 'supplier_name',
            'reorder_level_milli', 'reorder_to_milli', 'notes', 'archived', 'cost_minor']));
        foreach (['sku', 'name', 'unit', 'barcode', 'category', 'supplier_name', 'notes'] as $k) {
            if (array_key_exists($k, $out) && is_string($out[$k])) {
                $out[$k] = trim($out[$k]) === '' ? null : trim($out[$k]);
            }
        }
        if (array_key_exists('unit', $out) && $out['unit'] === null) {
            $out['unit'] = 'each';
        }
        if (isset($out['sku']) && is_string($out['sku'])) {
            $out['sku'] = mb_strtoupper($out['sku']);
        }

        return $out;
    }

    private function assertUnique(string $companyId, string $sku, mixed $barcode, ?string $except): void
    {
        $errors = [];
        if (Item::query()->where('company_id', $companyId)->whereRaw('upper(sku) = upper(?)', [trim($sku)])->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists()) {
            $errors['sku'] = ['Another item already has this code.'];
        }
        if (is_string($barcode) && trim($barcode) !== '' && Item::query()->where('company_id', $companyId)->where('barcode', trim($barcode))->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists()) {
            $errors['barcode'] = ['Another item already has this barcode.'];
        }
        if ($errors !== []) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', reset($errors)[0], ['errors' => $errors]);
        }
    }
}
