<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierConnection;
use App\Modules\Purchasing\Services\SupplierConnections;
use App\Modules\Purchasing\Services\SupplierPortal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The supplier API (Sprint 24D): a supplier's own system, with the key the
 * company approved, reads its orders from that company and answers them.
 */
final readonly class SupplierApiController
{
    public function __construct(private SupplierConnections $connections, private SupplierPortal $portal) {}

    public function me(Request $request): JsonResponse
    {
        return $this->connections->withKey($request->bearerToken(), fn (Supplier $s, SupplierConnection $c): JsonResponse => response()->json(['data' => [
            'supplier' => ['id' => $s->id, 'name' => $s->name], 'company_id' => $c->company_id, 'webhook_url' => $c->webhook_url,
        ]]));
    }

    public function orders(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', 'in:open,all'], 'since' => ['nullable', 'date']]);

        return $this->connections->withKey($request->bearerToken(), fn (Supplier $s, SupplierConnection $c): JsonResponse => response()->json(['data' => $this->portal->ordersAs(
            $s, $c->company_id, ($data['status'] ?? 'open') === 'open', isset($data['since']) ? Carbon::parse((string) $data['since']) : null)]));
    }

    public function order(Request $request, string $order): JsonResponse
    {
        return $this->connections->withKey($request->bearerToken(), fn (Supplier $s, SupplierConnection $c): JsonResponse => response()->json(['data' => $this->portal->orderAs($s, $c->company_id, $order)]));
    }

    public function answer(Request $request, string $order): JsonResponse
    {
        return $this->connections->withKey($request->bearerToken(), function (Supplier $s, SupplierConnection $c) use ($request, $order): JsonResponse {
            $data = $request->validate(['accept' => ['required', 'boolean'], 'promised_on' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:500'], 'name' => ['nullable', 'string', 'max:120']]);

            return response()->json(['data' => $this->portal->answerAs($s, $c->company_id, $order, (bool) $data['accept'], isset($data['promised_on']) ? (string) $data['promised_on'] : null,
                isset($data['note']) ? (string) $data['note'] : null, isset($data['name']) ? (string) $data['name'] : $s->name.' (system)')]);
        });
    }

    public function message(Request $request, string $order): JsonResponse
    {
        return $this->connections->withKey($request->bearerToken(), function (Supplier $s, SupplierConnection $c) use ($request, $order): JsonResponse {
            $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'name' => ['nullable', 'string', 'max:120']]);

            return response()->json(['data' => $this->portal->messageAs($s, $c->company_id, $order, isset($data['name']) ? (string) $data['name'] : $s->name.' (system)', (string) $data['body'])], 201);
        });
    }

    public function invoice(Request $request, string $order): JsonResponse
    {
        return $this->connections->withKey($request->bearerToken(), function (Supplier $s, SupplierConnection $c) use ($request, $order): JsonResponse {
            $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,heic', 'max:10240']]);
            $file = $request->file('file');

            return response()->json(['data' => $this->portal->invoiceAs($s, $c->company_id, $order, is_array($file) ? $file[0] : $file, 'api')], 201);
        });
    }
}
