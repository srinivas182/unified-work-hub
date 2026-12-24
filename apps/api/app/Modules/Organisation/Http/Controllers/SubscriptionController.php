<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Permissions;
use App\Modules\Organisation\Services\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Settings → Billing: the package, paying for it, and invoices (Sprint 29C). Group owners and admins only. */
final readonly class SubscriptionController
{
    public function __construct(private Subscription $subscription) {}

    /** @response array{data: array<string, mixed>} */
    public function show(): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);

        return response()->json(['data' => $this->subscription->show()]);
    }

    /** @response array{data: array<string, mixed>} */
    public function quote(Request $request): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);
        $data = $request->validate(['package' => ['required', 'string', 'max:60'], 'seats' => ['required', 'integer', 'min:1', 'max:10000']]);

        return response()->json(['data' => $this->subscription->send('quote', $data)]);
    }

    /**
     * Pay for a package, or change it. Returns where to pay, or done.
     *
     * @response array{data: array{url?: string, done?: bool, message?: string}}
     */
    public function checkout(Request $request): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);
        $data = $request->validate([
            'package' => ['required', 'string', 'max:60'],
            'seats' => ['required', 'integer', 'min:1', 'max:10000'],
            'method' => ['required', 'in:card,debit_order'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'billing_name' => ['required', 'string', 'min:2', 'max:160'],
            'vat_number' => ['nullable', 'regex:/^4\d{9}$/'],
            'address' => ['nullable', 'string', 'max:300'],
        ], ['vat_number.regex' => 'A South African VAT number is 10 digits starting with 4.']);

        return response()->json(['data' => $this->subscription->send('checkout', $data)]);
    }

    /** @response array{data: array{status: string, message: string}} */
    public function confirm(Request $request): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);

        return response()->json(['data' => $this->subscription->send('confirm', $request->validate(['reference' => ['required', 'string', 'max:80']]))]);
    }

    /** @response array{data: array{url: string}} */
    public function paymentMethod(Request $request): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);

        return response()->json(['data' => $this->subscription->send('payment-method', $request->validate(['method' => ['required', 'in:card,debit_order']]))]);
    }

    /** @response array{data: array<string, mixed>} */
    public function cancel(Request $request): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);

        return response()->json(['data' => $this->subscription->send('cancel', $request->validate(['cancel' => ['required', 'boolean']]))]);
    }

    public function pdf(string $invoice): Response
    {
        Gate::authorize(Permissions::GROUP_MANAGE);

        return response($this->subscription->pdf($invoice), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="invoice.pdf"', 'Cache-Control' => 'private, no-store']);
    }
}
