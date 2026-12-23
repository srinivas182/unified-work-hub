<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Services\SupplierConnections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Supplier connections: the company's side, the portal's side (Sprint 24D). */
final readonly class SupplierConnectionController
{
    public function __construct(private SupplierConnections $connections) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid']]);

        return response()->json(['data' => $this->connections->forCompany((string) $data['company_id'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'supplier_id' => ['required', 'uuid'],
            'webhook_url' => ['nullable', 'string', 'max:500'], 'contact_email' => ['nullable', 'email:rfc', 'max:200']]);

        return response()->json(['data' => $this->connections->create((string) $data['company_id'], (string) $data['supplier_id'],
            isset($data['webhook_url']) ? (string) $data['webhook_url'] : null, isset($data['contact_email']) ? (string) $data['contact_email'] : null)], 201);
    }

    public function approve(string $connection): JsonResponse
    {
        return response()->json(['data' => $this->connections->approve($connection)]);
    }

    public function status(Request $request, string $connection): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:active,paused,revoked']]);

        return response()->json(['data' => $this->connections->setStatus($connection, (string) $data['status'])]);
    }

    public function deliveries(string $connection): JsonResponse
    {
        return response()->json(['data' => $this->connections->deliveries($connection)]);
    }

    public function resend(string $delivery): JsonResponse
    {
        $this->connections->resend($delivery);

        return response()->json(null, 202);
    }

    // --- portal ---

    public function portal(string $token): JsonResponse
    {
        return response()->json(['data' => $this->connections->forSupplier($token)]);
    }

    public function request(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'webhook_url' => ['nullable', 'string', 'max:500'],
            'contact_email' => ['nullable', 'email:rfc', 'max:200'], 'name' => ['required', 'string', 'max:120']]);

        return response()->json(['data' => $this->connections->request($token, (string) $data['company_id'], isset($data['webhook_url']) ? (string) $data['webhook_url'] : null,
            isset($data['contact_email']) ? (string) $data['contact_email'] : null, (string) $data['name'])], 201);
    }

    public function reveal(string $token, string $connection): JsonResponse
    {
        return response()->json(['data' => $this->connections->reveal($token, $connection)])->header('Cache-Control', 'no-store');
    }

    public function rotate(string $token, string $connection): JsonResponse
    {
        return response()->json(['data' => $this->connections->rotate($token, $connection)])->header('Cache-Control', 'no-store');
    }

    public function webhook(Request $request, string $token, string $connection): JsonResponse
    {
        $data = $request->validate(['webhook_url' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->connections->setWebhook($token, $connection, isset($data['webhook_url']) ? (string) $data['webhook_url'] : null)]);
    }
}
