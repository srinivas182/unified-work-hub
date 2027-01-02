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
        $data = $request->validate(['provider' => ['required', 'string', 'regex:/^[a-z]{3,12}$/'], 'email' => ['nullable', 'email:rfc', 'max:160'],
            'amount' => ['nullable', 'integer', 'min:1', 'max:100000000000']]);

        return response()->json(['data' => ['url' => $this->invoices->pay($token, (string) $data['provider'], isset($data['email']) ? (string) $data['email'] : null,
            isset($data['amount']) ? (int) $data['amount'] : null)]]);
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
        $answer = $this->invoices->notified('paystack', null, [], (string) $request->getContent(), ['x-paystack-signature' => (string) $request->header('x-paystack-signature', '')]);

        return response()->noContent($answer === PublicInvoices::REFUSED ? 400 : 200);
    }

    /** Payfast's notification for one payment attempt. */
    public function payfast(Request $request, string $attempt): Response
    {
        return $this->webhook($request, 'payfast', $attempt);
    }

    /**
     * Any provider's notification (Sprint 56B): to one attempt's address, or to the
     * company's (Yoco, Stripe, Netcash). Each is checked with the provider before it counts.
     */
    public function webhook(Request $request, string $provider, ?string $attempt = null): Response
    {
        /** @var array<string, string> $fields */
        $fields = array_map('strval', array_filter($request->request->all(), 'is_scalar'));
        $headers = [];
        foreach (['x-paystack-signature', 'stripe-signature', 'webhook-id', 'webhook-timestamp', 'webhook-signature', 'ik-appid', 'ik-sign'] as $name) {
            $headers[$name] = (string) $request->header($name, '');
        }
        $answer = $this->invoices->notified($provider, $attempt, $fields, (string) $request->getContent(), $headers);

        return response()->noContent($answer === PublicInvoices::REFUSED ? 400 : 200);
    }
}
