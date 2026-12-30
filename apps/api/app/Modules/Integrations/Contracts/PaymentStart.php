<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/** Where to send the payer, and the provider's own id for the payment when it gives one (Sprint 56B). */
final readonly class PaymentStart
{
    public function __construct(public string $url, public ?string $providerReference = null) {}
}
