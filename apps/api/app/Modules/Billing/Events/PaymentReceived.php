<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Money came in against an invoice (published event, Sprint 22D). The ledger (Sprint 32) posts from it. */
final readonly class PaymentReceived
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $invoiceId,
        public string $paymentId,
        public int $amountMinor,
        public string $method,
        public string $receivedOn,
        public bool $paidInFull,
    ) {}
}
