<?php

declare(strict_types=1);

namespace App\Modules\Assets\Http\Controllers;

use App\Modules\Assets\Models\Asset;
use App\Modules\Assets\Services\Fleet;
use App\Modules\Assets\Services\Labels;
use App\Modules\Assets\Services\Logbook;
use App\Modules\Assets\Services\Maintenance;
use App\Modules\Assets\Services\Register;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Equipment and vehicles, maintenance plans, readings and faults (Sprint 41A, ADR-0115). */
final readonly class AssetController
{
    public const METER = ['integer', 'min:0', 'max:100000000'];

    public function __construct(private Register $register, private Maintenance $maintenance, private Fleet $fleet, private Logbook $logbook, private Labels $labels) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::in(Asset::KINDS)], 'retired' => ['nullable', 'boolean']]);
        $list = $this->register->list((string) $data['company_id'], $data['q'] ?? null, $data['kind'] ?? null, (bool) ($data['retired'] ?? false));

        return response()->json(['data' => $list['assets'], 'summary' => $list['summary']]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], ...$this->rules(true)]);

        return response()->json(['data' => $this->register->create((string) $data['company_id'], $data)], 201);
    }

    public function show(string $asset): JsonResponse
    {
        return response()->json(['data' => $this->register->show($asset)]);
    }

    public function update(Request $request, string $asset): JsonResponse
    {
        return response()->json(['data' => $this->register->update($asset, $request->validate($this->rules(false)))]);
    }

    public function maintenance(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->maintenance->overview((string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'])]);
    }

    public function addPlan(Request $request, string $asset): JsonResponse
    {
        return response()->json(['data' => $this->maintenance->addPlan($asset, $request->validate($this->planRules(true)))], 201);
    }

    public function updatePlan(Request $request, string $plan): JsonResponse
    {
        return response()->json(['data' => $this->maintenance->updatePlan($plan, $request->validate([...$this->planRules(false), 'active' => ['sometimes', 'boolean']]))]);
    }

    public function done(Request $request, string $plan): JsonResponse
    {
        $data = $request->validate(['on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'meter' => ['nullable', ...self::METER],
            'cost_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000'], 'note' => ['nullable', 'string', 'max:400']]);

        return response()->json(['data' => $this->maintenance->done($plan, $data['on'] ?? null, isset($data['meter']) ? (int) $data['meter'] : null,
            isset($data['cost_minor']) ? (int) $data['cost_minor'] : null, $data['note'] ?? null)]);
    }

    public function makeJob(string $plan): JsonResponse
    {
        return response()->json(['data' => $this->maintenance->makeJobNow($plan)], 201);
    }

    public function reading(Request $request, string $asset): JsonResponse
    {
        $data = $request->validate(['reading' => ['required', ...self::METER], 'note' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => $this->maintenance->reading($asset, (int) $data['reading'], $data['note'] ?? null)], 201);
    }

    public function log(Request $request, string $asset): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['fault', 'repair', 'inspection', 'note'])], 'note' => ['required', 'string', 'min:3', 'max:500'],
            'on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'cost_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000'], 'make_job' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $this->maintenance->log($asset, (string) $data['kind'], $data['on'] ?? null, trim((string) $data['note']),
            isset($data['cost_minor']) ? (int) $data['cost_minor'] : null, (bool) ($data['make_job'] ?? false))], 201);
    }

    public function trips(Request $request, string $asset): JsonResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $to = $data['to'] ?? Maintenance::today()->toDateString();
        $from = $data['from'] ?? Maintenance::today()->subDays(30)->toDateString();

        return response()->json(['data' => $this->fleet->trips($asset, (string) $from, (string) $to)]);
    }

    public function logTrip(Request $request, string $asset): JsonResponse
    {
        $data = $request->validate(['trip_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'from_place' => ['required', 'string', 'min:2', 'max:120'],
            'to_place' => ['required', 'string', 'min:2', 'max:120'], 'purpose' => ['required', Rule::in(['business', 'private'])], 'reason' => ['nullable', 'string', 'max:200'],
            'odometer_start' => ['nullable', ...self::METER], 'odometer_end' => ['required', ...self::METER], 'job_id' => ['nullable', 'uuid'], 'client_ref' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->fleet->logTrip($asset, ['trip_on' => (string) $data['trip_on'], 'from_place' => (string) $data['from_place'],
            'to_place' => (string) $data['to_place'], 'purpose' => (string) $data['purpose'], 'reason' => $data['reason'] ?? null,
            'odometer_start' => isset($data['odometer_start']) ? (int) $data['odometer_start'] : null, 'odometer_end' => (int) $data['odometer_end'],
            'job_id' => $data['job_id'] ?? null, 'client_ref' => $data['client_ref'] ?? null])], 201);
    }

    public function mine(): JsonResponse
    {
        return response()->json(['data' => $this->register->mine()]);
    }

    public function lookup(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->register->lookup((string) $request->validate(['code' => ['required', 'string', 'max:300']])['code'])]);
    }

    /** The SARS travel logbook for a tax year, as JSON, a PDF or a spreadsheet (CSV). */
    public function logbook(Request $request, string $asset): JsonResponse|Response
    {
        $d = $request->validate(['tax_year' => ['nullable', 'integer', 'min:2000', 'max:2100'], 'format' => ['sometimes', Rule::in(['json', 'pdf', 'csv'])]]);
        $year = $this->logbook->year($asset, (int) ($d['tax_year'] ?? Logbook::taxYearOf(Maintenance::today())));
        $format = (string) ($d['format'] ?? 'json');
        if ($format === 'json') {
            return response()->json(['data' => $year]);
        }
        $companyId = $year['asset']['company_id'];
        $this->logbook->downloaded($asset, $companyId, $year['tax_year'], $format);
        $name = 'logbook-'.preg_replace('/[^A-Za-z0-9]+/', '-', $year['asset']['registration'] ?? $year['asset']['tag']).'-'.$year['tax_year'];

        return $format === 'pdf'
            ? response($this->logbook->pdf($year, $companyId), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"', 'Cache-Control' => 'private, no-store'])
            : response($this->logbook->csv($year), 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$name.'.csv"', 'Cache-Control' => 'private, no-store']);
    }

    /** Labels with QR codes to print and stick on. */
    public function labels(Request $request): Response
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'ids' => ['sometimes', 'array', 'max:240'], 'ids.*' => ['uuid']]);
        /** @var list<string> $ids */
        $ids = array_values($d['ids'] ?? []);

        return response($this->labels->pdf((string) $d['company_id'], $ids, $request->getSchemeAndHttpHost()), 200,
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="equipment-labels.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function moveVans(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->fleet->moveVans((string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'])], 201);
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'min:2', 'max:160'], 'tag' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'],
            'kind' => [$creating ? 'sometimes' : 'sometimes', Rule::in(Asset::KINDS)], 'category' => ['sometimes', 'nullable', 'string', 'max:60'],
            'make' => ['sometimes', 'nullable', 'string', 'max:60'], 'model' => ['sometimes', 'nullable', 'string', 'max:80'], 'serial' => ['sometimes', 'nullable', 'string', 'max:80'],
            'location' => ['sometimes', 'nullable', 'string', 'max:120'], 'holder_id' => ['sometimes', 'nullable', 'uuid'], 'status' => ['sometimes', Rule::in(Asset::STATUSES)],
            'bought_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'cost_minor' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'warranty_until' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'meter_unit' => ['sometimes', 'nullable', Rule::in(['km', 'hours'])],
            'meter_reading' => ['sometimes', 'nullable', ...self::METER], 'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'registration' => ['sometimes', 'nullable', 'string', 'min:3', 'max:20', 'regex:/^[A-Za-z0-9 -]+$/'], 'vin' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[A-HJ-NPR-Za-hj-npr-z0-9]+$/'],
            'year' => ['sometimes', 'nullable', 'integer', 'min:1950', 'max:2100'], 'disc_expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'roadworthy_expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'insurance_expires_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'insurer' => ['sometimes', 'nullable', 'string', 'max:80'],
        ];
    }

    /** @return array<string, list<mixed>> */
    private function planRules(bool $creating): array
    {
        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:80'], 'every_months' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
            'every_meter' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'], 'last_done_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'last_done_meter' => ['sometimes', 'nullable', ...self::METER], 'next_due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'next_due_meter' => ['sometimes', 'nullable', ...self::METER], 'lead_days' => ['sometimes', 'integer', 'min:0', 'max:180'],
            'lead_meter' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'], 'make_job' => ['sometimes', 'boolean'], 'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'checklist' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
