<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/** What the payment provider says happened to a payment (Sprint 22D). */
final readonly class PaymentResult
{
    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    public function __construct(
        public string $reference,
        public string $status,
        public int $amountMinor,
        public ?string $providerReference = null,
    ) {}
}
