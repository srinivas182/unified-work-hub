<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/**
 * Taking a payment through a provider the company connected on the
 * Integrations page (published interface, Sprint 22D). Paystack and Payfast
 * take payments now; Ozow, Yoco and Peach follow.
 */
interface PaymentLinks
{
    /** @return list<string> providers that can take a payment for this company now */
    public function available(?string $companyId): array;

    /** Where to send the payer. Throws a problem (422/502) when the provider refuses. */
    public function start(?string $companyId, string $provider, PaymentRequest $request): string;

    /** Asks the provider what happened to a payment. */
    public function verify(?string $companyId, string $provider, string $reference): PaymentResult;

    /**
     * Reads a provider's notification. Null when it isn't genuine (bad
     * signature, or the provider doesn't confirm it).
     *
     * @param  array<string, string>  $fields  form or JSON fields
     * @param  array<string, string>  $headers  lower-case header names
     */
    public function notification(?string $companyId, string $provider, array $fields, string $rawBody, array $headers): ?PaymentResult;
}
