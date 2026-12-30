<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services\Gateways;

use App\Modules\Integrations\Contracts\PaymentRequest;
use App\Modules\Integrations\Contracts\PaymentResult;
use App\Modules\Integrations\Contracts\PaymentStart;

/**
 * One payment provider (Sprint 56B, ADR-0159). `$c` is the company's connection:
 * id, mode (test|live), credentials (secrets) and settings.
 *
 * @phpstan-type Conn array{id: string, provider: string, mode: string, credentials: array<string, string>, settings: array<string, mixed>}
 */
interface Gateway
{
    /** @return list<string>|null currencies it takes; null for any */
    public function currencies(): ?array;

    /** @param Conn $c */
    public function start(array $c, PaymentRequest $request): PaymentStart;

    /**
     * Asks the provider what happened. PENDING when it can only answer by notification.
     *
     * @param  Conn  $c
     */
    public function verify(array $c, string $reference, ?string $providerReference): PaymentResult;

    /**
     * A notification, or null when it isn't genuine.
     *
     * @param  Conn  $c
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $headers  lower-case names
     */
    public function notification(array $c, array $fields, string $rawBody, array $headers): ?PaymentResult;

    /**
     * Which payment a notification is about, before it is checked (to find the attempt).
     *
     * @param  array<string, string>  $fields
     * @return array{reference?: string, provider_reference?: string}
     */
    public function lookup(array $fields, string $rawBody): array;
}
