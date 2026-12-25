<?php

declare(strict_types=1);

namespace App\Modules\Stock\Http\Controllers;

use App\Modules\Stock\Models\Location;
use App\Modules\Stock\Services\Catalogue;
use App\Modules\Stock\Services\JobParts;
use App\Modules\Stock\Services\Moves;
use App\Modules\Stock\Services\Reorders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Stock items, places, receiving, moving, correcting and counting (Sprint 40A, ADR-0112). */
final readonly class StockController
{
    public const QTY = ['required', 'integer', 'min:-1000000000000', 'max:1000000000000'];

    public function __construct(private Catalogue $catalogue, private Moves $moves, private Reorders $reorders, private JobParts $parts) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'q' => ['nullable', 'string', 'max:100'], 'location_id' => ['nullable', 'uuid'],
            'low' => ['nullable', 'boolean'], 'archived' => ['nullable', 'boolean']]);
        $list = $this->catalogue->list((string) $data['company_id'], $data['q'] ?? null, $data['location_id'] ?? null, (bool) ($data['low'] ?? false), (bool) ($data['archived'] ?? false));

        return response()->json(['data' => $list['items'], 'summary' => $list['summary']]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'code' => ['required', 'string', 'max:64']]);

        return response()->json(['data' => $this->catalogue->lookup((string) $data['company_id'], (string) $data['code'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], ...$this->itemRules(true)]);

        return response()->json(['data' => $this->catalogue->create((string) $data['company_id'], $data)], 201);
    }

    public function show(string $item): JsonResponse
    {
        return response()->json(['data' => $this->catalogue->show($item)]);
    }

    public function update(Request $request, string $item): JsonResponse
    {
        return response()->json(['data' => $this->catalogue->update($item, $request->validate([...$this->itemRules(false), 'archived' => ['sometimes', 'boolean']]))]);
    }

    public function level(Request $request, string $item, string $location): JsonResponse
    {
        $data = $request->validate(['min_milli' => ['nullable', 'integer', 'min:0', 'max:1000000000000'], 'max_milli' => ['nullable', 'integer', 'min:0', 'max:1000000000000']]);

        return response()->json(['data' => $this->catalogue->setLevel($item, $location, isset($data['min_milli']) ? (int) $data['min_milli'] : null, isset($data['max_milli']) ? (int) $data['max_milli'] : null)]);
    }

    public function adjust(Request $request, string $item): JsonResponse
    {
        $data = $request->validate(['location_id' => ['required', 'uuid'], 'on_hand_milli' => self::QTY, 'reason' => ['required', 'string', 'min:3', 'max:200']]);

        return response()->json(['data' => $this->moves->adjust($item, (string) $data['location_id'], (int) $data['on_hand_milli'], trim((string) $data['reason']))]);
    }

    public function locations(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'archived' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->catalogue->locations((string) $data['company_id'], (bool) ($data['archived'] ?? false))]);
    }

    public function addLocation(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'kind' => ['required', Rule::in(Location::KINDS)], 'holder_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->catalogue->addLocation((string) $data['company_id'], ['name' => (string) $data['name'], 'kind' => (string) $data['kind'], 'holder_id' => $data['holder_id'] ?? null])], 201);
    }

    public function updateLocation(Request $request, string $location): JsonResponse
    {
        $data = $request->validate(['name' => ['sometimes', 'string', 'min:2', 'max:80'], 'kind' => ['sometimes', Rule::in(Location::KINDS)], 'holder_id' => ['sometimes', 'nullable', 'uuid'],
            'archived' => ['sometimes', 'boolean'], 'receives_deliveries' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->catalogue->updateLocation($location, $data)]);
    }

    public function receive(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'location_id' => ['required', 'uuid'], 'note' => ['nullable', 'string', 'max:200'],
            'lines' => ['required', 'array', 'min:1', 'max:200'], 'lines.*.item_id' => ['required', 'uuid'], 'lines.*.quantity_milli' => self::QTY,
            'lines.*.unit_cost_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000']]);
        $lines = array_map(static fn (array $l): array => ['item_id' => (string) $l['item_id'], 'quantity_milli' => (int) $l['quantity_milli'],
            'unit_cost_minor' => isset($l['unit_cost_minor']) ? (int) $l['unit_cost_minor'] : null], array_values((array) $data['lines']));

        return response()->json(['data' => $this->moves->receive((string) $data['company_id'], (string) $data['location_id'], $lines, $data['note'] ?? null)], 201);
    }

    public function move(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'from_location_id' => ['required', 'uuid'], 'to_location_id' => ['required', 'uuid'], 'note' => ['nullable', 'string', 'max:200'],
            'lines' => ['required', 'array', 'min:1', 'max:200'], 'lines.*.item_id' => ['required', 'uuid'], 'lines.*.quantity_milli' => self::QTY]);
        $lines = array_map(static fn (array $l): array => ['item_id' => (string) $l['item_id'], 'quantity_milli' => (int) $l['quantity_milli']], array_values((array) $data['lines']));

        return response()->json(['data' => $this->moves->move((string) $data['company_id'], (string) $data['from_location_id'], (string) $data['to_location_id'], $lines, $data['note'] ?? null)], 201);
    }

    public function count(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'location_id' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:500'], 'lines.*.item_id' => ['required', 'uuid'], 'lines.*.counted_milli' => self::QTY]);
        $lines = array_map(static fn (array $l): array => ['item_id' => (string) $l['item_id'], 'counted_milli' => (int) $l['counted_milli']], array_values((array) $data['lines']));

        return response()->json(['data' => $this->moves->count((string) $data['company_id'], (string) $data['location_id'], $lines)], 201);
    }

    public function reorders(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reorders->list((string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'])]);
    }

    public function requestReorders(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'send' => ['sometimes', 'boolean'], 'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.reorder_id' => ['required', 'uuid'], 'lines.*.quantity_milli' => self::QTY]);
        $lines = array_map(static fn (array $l): array => ['reorder_id' => (string) $l['reorder_id'], 'quantity_milli' => (int) $l['quantity_milli']], array_values((array) $data['lines']));

        return response()->json(['data' => $this->reorders->request((string) $data['company_id'], $lines, (bool) ($data['send'] ?? true))], 201);
    }

    public function dismissReorder(string $reorder): JsonResponse
    {
        $this->reorders->dismiss($reorder);

        return response()->json(null, 204);
    }

    public function jobParts(string $job): JsonResponse
    {
        return response()->json(['data' => $this->parts->forJob($job)]);
    }

    public function useParts(Request $request, string $job): JsonResponse
    {
        [$place, $lines, $ref] = $this->partLines($request);

        return response()->json(['data' => $this->parts->use($job, $place, $lines, $ref)], 201);
    }

    public function returnParts(Request $request, string $job): JsonResponse
    {
        [$place, $lines, $ref] = $this->partLines($request);

        return response()->json(['data' => $this->parts->giveBack($job, $place, $lines, $ref)], 201);
    }

    /** @return array{0: string|null, 1: list<array{item_id: string, quantity_milli: int}>, 2: string|null} */
    private function partLines(Request $request): array
    {
        $data = $request->validate(['location_id' => ['nullable', 'uuid'], 'client_ref' => ['nullable', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:50'], 'lines.*.item_id' => ['required', 'uuid'], 'lines.*.quantity_milli' => self::QTY]);

        return [isset($data['location_id']) ? (string) $data['location_id'] : null,
            array_map(static fn (array $l): array => ['item_id' => (string) $l['item_id'], 'quantity_milli' => (int) $l['quantity_milli']], array_values((array) $data['lines'])),
            isset($data['client_ref']) ? (string) $data['client_ref'] : null];
    }

    /** @return array<string, list<mixed>> */
    private function itemRules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'sku' => [$req, 'string', 'min:1', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'], 'name' => [$req, 'string', 'min:2', 'max:160'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:20'], 'barcode' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'category' => ['sometimes', 'nullable', 'string', 'max:60'], 'cost_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000000'],
            'sell_price_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'], 'supplier_id' => ['sometimes', 'nullable', 'uuid'],
            'supplier_name' => ['sometimes', 'nullable', 'string', 'max:160'], 'reorder_level_milli' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000000'],
            'reorder_to_milli' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000000'], 'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
