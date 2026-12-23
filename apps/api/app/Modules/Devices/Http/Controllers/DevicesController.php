<?php

declare(strict_types=1);

namespace App\Modules\Devices\Http\Controllers;

use App\Modules\Devices\Services\ClientIt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A client's devices and contract; devices on a ticket (Sprint 28C). */
final readonly class DevicesController
{
    public function __construct(private ClientIt $it) {}

    public function client(string $client): JsonResponse
    {
        return response()->json(['data' => $this->it->forClient($client)]);
    }

    public function addDevice(Request $request, string $client): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:120'], 'kind' => ['required', 'in:laptop,desktop,printer,router,switch,server,phone,cctv,other'],
            'make_model' => ['nullable', 'string', 'max:120'], 'serial' => ['nullable', 'string', 'max:80'], 'site' => ['nullable', 'string', 'max:120'],
            'used_by' => ['nullable', 'string', 'max:120'], 'purchased_on' => ['nullable', 'date'], 'warranty_ends_on' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $this->it->saveDevice(null, $d + ['client_id' => $client])], 201);
    }

    public function saveDevice(Request $request, string $device): JsonResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'kind' => ['required', 'in:laptop,desktop,printer,router,switch,server,phone,cctv,other'],
            'make_model' => ['nullable', 'string', 'max:120'], 'serial' => ['nullable', 'string', 'max:80'], 'site' => ['nullable', 'string', 'max:120'],
            'used_by' => ['nullable', 'string', 'max:120'], 'purchased_on' => ['nullable', 'date'], 'warranty_ends_on' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $this->it->saveDevice($device, $d)]);
    }

    public function removeDevice(string $device): Response
    {
        $this->it->archiveDevice($device);

        return response()->noContent();
    }

    public function forJob(string $job): JsonResponse
    {
        return response()->json(['data' => $this->it->forJob($job)]);
    }

    public function link(Request $request, string $job): JsonResponse
    {
        $d = $request->validate(['device_id' => ['required', 'uuid'], 'on' => ['required', 'boolean']]);

        return response()->json(['data' => $this->it->link($job, (string) $d['device_id'], (bool) $d['on'])]);
    }

    public function addContract(Request $request, string $client): JsonResponse
    {
        $d = $request->validate(['company_id' => ['required', 'uuid'], 'plan' => ['required', 'string', 'max:60'], 'monthly_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'respond_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'], 'resolve_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'], 'after_hours' => ['nullable', 'boolean'],
            'monthly_fee_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'starts_on' => ['required', 'date'], 'ends_on' => ['nullable', 'date'],
            'visit_every_months' => ['nullable', 'integer', 'min:1', 'max:24'], 'next_visit_on' => ['nullable', 'date'], 'visit_owner_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->it->saveContract(null, $d + ['client_id' => $client])], 201);
    }

    public function saveContract(Request $request, string $contract): JsonResponse
    {
        $d = $request->validate(['plan' => ['required', 'string', 'max:60'], 'monthly_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'respond_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'], 'resolve_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'], 'after_hours' => ['nullable', 'boolean'],
            'monthly_fee_minor' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'starts_on' => ['required', 'date'], 'ends_on' => ['nullable', 'date'],
            'visit_every_months' => ['nullable', 'integer', 'min:1', 'max:24'], 'next_visit_on' => ['nullable', 'date'], 'visit_owner_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->it->saveContract($contract, $d)]);
    }
}
