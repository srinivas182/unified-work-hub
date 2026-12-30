<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/** What to collect, and where to send the payer afterwards (Sprint 22D). */
final readonly class PaymentRequest
{
    public function __construct(
        public string $reference,
        public int $amountMinor,
        public string $currency,
        public string $description,
        public ?string $email,
        public string $returnUrl,
        public string $cancelUrl,
        public string $notifyUrl,
        // Sprint 56B: one address per company, for providers that register a single webhook (Yoco).
        public ?string $accountNotifyUrl = null,
    ) {}
}
