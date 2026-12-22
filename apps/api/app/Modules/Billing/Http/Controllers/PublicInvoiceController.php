<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Services\PublicInvoices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The client's invoice page and the payment providers' notifications
 * (Sprint 22D). The personal link's token is the only key.
 *
 * @unauthenticated
 */
final readonly class PublicInvoiceController
{
    public function __construct(private PublicInvoices $invoices) {}

    /** @response array{data: array<string, mixed>} */
    public function show(string $token): JsonResponse
    {
        return response()->json(['data' => $this->invoices->show($token)]);
    }

    public function pdf(string $token): Response
    {
        return response($this->invoices->pdf($token), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="invoice.pdf"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Starts paying what's owed with a connected provider; returns where to go.
     *
     * @response array{data: array{url: string}}
     */
    public function pay(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['provider' => ['required', 'in:paystack,payfast'], 'email' => ['nullable', 'email:rfc', 'max:160']]);

        return response()->json(['data' => ['url' => $this->invoices->pay($token, (string) $data['provider'], isset($data['email']) ? (string) $data['email'] : null)]]);
    }

    /**
     * Back from the provider: checks with the provider and shows the result.
     *
     * @response array{data: array<string, mixed>}
     */
    public function returned(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:64']]);

        return response()->json(['data' => $this->invoices->returned($token, (string) $data['reference'])]);
    }

    /** Paystack's signed webhook. Always 200 for genuine ones so Paystack stops retrying. */
    public function paystack(Request $request): Response
    {
        $ok = $this->invoices->notified('paystack', null, [], (string) $request->getContent(), ['x-paystack-signature' => (string) $request->header('x-paystack-signature', '')]);

        return response()->noContent($ok ? 200 : 400);
    }

    /** Payfast's notification for one payment attempt. */
    public function payfast(Request $request, string $attempt): Response
    {
        /** @var array<string, string> $fields */
        $fields = array_map('strval', array_filter($request->request->all(), 'is_scalar'));
        $ok = $this->invoices->notified('payfast', $attempt, $fields, (string) $request->getContent(), []);

        return response()->noContent($ok ? 200 : 400);
    }
}
