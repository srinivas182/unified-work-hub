<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Http\Controllers;

use App\Modules\Delivery\Services\Fleet;
use App\Modules\Delivery\Services\Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Tracking links and fleet paperwork (Sprint 28B-2). */
final readonly class FleetController
{
    public function __construct(private Fleet $fleet, private Tracking $tracking) {}

    public function trackingLink(string $stop): JsonResponse
    {
        return response()->json(['data' => $this->tracking->link($stop)]);
    }

    public function track(string $token): JsonResponse
    {
        return response()->json(['data' => $this->tracking->page($token)]);
    }

    public function index(string $company): JsonResponse
    {
        return response()->json(['data' => $this->fleet->list($company)]);
    }

    public function addVehicle(Request $request, string $company): JsonResponse
    {
        $d = $request->validate(['registration' => ['required', 'string', 'max:20'], 'description' => ['nullable', 'string', 'max:120'], 'driver_id' => ['nullable', 'uuid'],
            'disc_expires_on' => ['nullable', 'date'], 'service_due_on' => ['nullable', 'date'], 'roadworthy_expires_on' => ['nullable', 'date']]);

        return response()->json(['data' => $this->fleet->saveVehicle($company, null, $d)], 201);
    }

    public function saveVehicle(Request $request, string $company, string $vehicle): JsonResponse
    {
        $d = $request->validate(['registration' => ['sometimes', 'string', 'max:20'], 'description' => ['nullable', 'string', 'max:120'], 'driver_id' => ['nullable', 'uuid'],
            'disc_expires_on' => ['nullable', 'date'], 'service_due_on' => ['nullable', 'date'], 'roadworthy_expires_on' => ['nullable', 'date']]);

        return response()->json(['data' => $this->fleet->saveVehicle($company, $vehicle, $d)]);
    }

    public function removeVehicle(string $company, string $vehicle): Response
    {
        $this->fleet->archiveVehicle($company, $vehicle);

        return response()->noContent();
    }

    public function savePapers(Request $request, string $company, string $user): JsonResponse
    {
        $d = $request->validate(['licence_expires_on' => ['nullable', 'date'], 'licence_code' => ['nullable', 'string', 'max:8'], 'prdp_expires_on' => ['nullable', 'date']]);

        return response()->json(['data' => $this->fleet->savePapers($company, $user, $d)]);
    }
}
