<?php

declare(strict_types=1);

namespace App\Modules\Property\Http\Controllers;

use App\Modules\Property\Services\Inspections;
use App\Modules\Property\Services\Leases;
use App\Modules\Property\Services\PropertyAccess;
use App\Modules\Property\Services\Repairs;
use App\Modules\Property\Services\Units;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Units, leases, repairs on work orders and inspections (Sprint 28A). */
final readonly class PropertyController
{
    private const UNIT = ['company_id' => ['sometimes', 'uuid'], 'building' => ['nullable', 'string', 'max:120'], 'label' => ['required', 'string', 'max:60'],
        'address' => ['nullable', 'string', 'max:240'], 'owner_name' => ['nullable', 'string', 'max:120'], 'owner_phone' => ['nullable', 'string', 'max:20'],
        'owner_email' => ['nullable', 'string', 'max:190'], 'approval_limit_minor' => ['nullable', 'integer', 'min:0', 'max:100000000']];

    private const LEASE = ['tenant_name' => ['required', 'string', 'max:120'], 'tenant_phone' => ['nullable', 'string', 'max:20'], 'tenant_email' => ['nullable', 'string', 'max:190'],
        'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date'], 'rent_minor' => ['required', 'integer', 'min:1', 'max:100000000'],
        'deposit_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'escalation_bp' => ['nullable', 'integer', 'min:0', 'max:5000']];

    public function __construct(private Units $units, private Leases $leases, private Repairs $repairs, private Inspections $inspections, private PropertyAccess $property) {}

    public function units(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['nullable', 'uuid'], 'q' => ['nullable', 'string', 'max:80']]);

        return response()->json(['data' => $this->units->list(isset($d['company_id']) ? (string) $d['company_id'] : null, isset($d['q']) ? (string) $d['q'] : null)]);
    }

    public function unit(string $unit): JsonResponse
    {
        return response()->json(['data' => $this->units->detail($unit)]);
    }

    public function addUnit(Request $request): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid']] + self::UNIT);

        return response()->json(['data' => $this->units->save(null, $d)], 201);
    }

    public function saveUnit(Request $request, string $unit): JsonResponse
    {
        return response()->json(['data' => $this->units->save($unit, $request->validate(self::UNIT))]);
    }

    public function removeUnit(string $unit): Response
    {
        $this->units->archive($unit);

        return response()->noContent();
    }

    public function addLease(Request $request, string $unit): JsonResponse
    {
        return response()->json(['data' => $this->leases->save($unit, null, $request->validate(self::LEASE))], 201);
    }

    public function saveLease(Request $request, string $unit, string $lease): JsonResponse
    {
        return response()->json(['data' => $this->leases->save($unit, $lease, $request->validate(self::LEASE))]);
    }

    public function endLease(string $lease): JsonResponse
    {
        return response()->json(['data' => $this->leases->end($lease)]);
    }

    public function repair(string $job): JsonResponse
    {
        return response()->json(['data' => $this->repairs->forJob($job)]);
    }

    public function askContractor(Request $request, string $job): JsonResponse
    {
        $d = $request->validate(['unit_id' => ['required', 'uuid'], 'contractor_name' => ['required', 'string', 'max:120'], 'contractor_phone' => ['nullable', 'string', 'max:20']]);

        return response()->json(['data' => $this->repairs->ask($job, (string) $d['unit_id'], (string) $d['contractor_name'], isset($d['contractor_phone']) ? (string) $d['contractor_phone'] : null)]);
    }

    public function ownerLink(string $repair): JsonResponse
    {
        return response()->json(['data' => $this->repairs->ownerLink($repair)]);
    }

    public function approveRepair(string $repair): JsonResponse
    {
        return response()->json(['data' => $this->repairs->approve($repair)]);
    }

    public function inspectionTemplate(Request $request, string $lease): JsonResponse
    {
        $d = $request->validate(['kind' => ['required', 'in:ingoing,outgoing']]);

        return response()->json(['data' => $this->inspections->template($lease, (string) $d['kind'])]);
    }

    public function startInspection(Request $request, string $lease): JsonResponse
    {
        $d = $request->validate(['kind' => ['required', 'in:ingoing,outgoing']]);

        return response()->json(['data' => $this->inspections->start($lease, (string) $d['kind'])], 201);
    }

    public function offlineInspection(Request $request, string $lease): JsonResponse
    {
        $d = $request->validate(['client_ref' => ['required', 'uuid'], 'kind' => ['required', 'in:ingoing,outgoing'], 'rooms' => ['required', 'json'],
            'sign' => ['nullable', 'boolean'], 'tenant_name' => ['nullable', 'string', 'max:120'], 'photos' => ['nullable', 'array', 'max:120'], 'photos.*' => ['file', 'max:10240']]);

        return response()->json(['data' => $this->inspections->offline($lease, (string) $d['client_ref'], (string) $d['kind'], self::rooms((string) $d['rooms']),
            self::keyedFiles($request), (bool) ($d['sign'] ?? false), isset($d['tenant_name']) ? (string) $d['tenant_name'] : null)], 201);
    }

    public function inspection(string $inspection): JsonResponse
    {
        return response()->json(['data' => $this->inspections->show($inspection)]);
    }

    public function saveInspection(Request $request, string $inspection): JsonResponse
    {
        $d = $request->validate(['rooms' => ['required', 'json'], 'photos' => ['nullable', 'array', 'max:40'], 'photos.*' => ['file', 'max:10240']]);

        return response()->json(['data' => $this->inspections->save($inspection, self::rooms((string) $d['rooms']), self::keyedFiles($request))]);
    }

    public function signInspection(string $inspection): JsonResponse
    {
        return response()->json(['data' => $this->inspections->sign($inspection)]);
    }

    public function tenantSignsHere(Request $request, string $inspection): JsonResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120']]);

        return response()->json(['data' => $this->inspections->tenantSignHere($inspection, (string) $d['name'])]);
    }

    public function photo(Request $request): StreamedResponse
    {
        $path = (string) $request->query('p', '');
        $group = (string) $request->attributes->get('uwh.group_id');
        abort_unless($group !== '' && str_starts_with($path, $group.'/') && ! str_contains($path, '..') && $this->property->disk()->exists($path), 404);

        return $this->property->disk()->download($path, basename($path), ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=1800']);
    }

    /** @return array<int|string, mixed> */
    private static function rooms(string $json): array
    {
        $rooms = json_decode($json, true);

        return is_array($rooms) ? $rooms : [];
    }

    /** @return array<string, UploadedFile> photos sent as photos[<key>] */
    private static function keyedFiles(Request $request): array
    {
        $files = $request->file('photos');
        $out = [];
        foreach (is_array($files) ? $files : [] as $key => $file) {
            if ($file instanceof UploadedFile && is_string($key) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,39}$/', $key) === 1) {
                $out[$key] = $file;
            }
        }

        return $out;
    }
}
