<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/**
 * Taking a payment through a provider the company connected on the
 * Integrations page (published interface, Sprint 22D). Since Sprint 56B:
 * Paystack, Payfast, Yoco, Ozow, Peach Payments, iKhokha, Netcash, PayPal and Stripe.
 */
interface PaymentLinks
{
    /** @return list<string> providers that can take a payment for this company now (in this currency, when given) */
    public function available(?string $companyId, ?string $currency = null): array;

    /** Where to send the payer, and the provider's own id. Throws a problem (422/502) when the provider refuses. */
    public function start(?string $companyId, string $provider, PaymentRequest $request): PaymentStart;

    /** Asks the provider what happened to a payment. */
    public function verify(?string $companyId, string $provider, string $reference, ?string $providerReference = null): PaymentResult;

    /**
     * Which payment a provider's notification is about, before it is checked.
     *
     * @param  array<string, string>  $fields
     * @return array{reference?: string, provider_reference?: string}
     */
    public function lookup(string $provider, array $fields, string $rawBody): array;

    /**
     * Reads a provider's notification. Null when it isn't genuine (bad
     * signature, or the provider doesn't confirm it).
     *
     * @param  array<string, string>  $fields  form or JSON fields
     * @param  array<string, string>  $headers  lower-case header names
     */
    public function notification(?string $companyId, string $provider, array $fields, string $rawBody, array $headers): ?PaymentResult;
}
