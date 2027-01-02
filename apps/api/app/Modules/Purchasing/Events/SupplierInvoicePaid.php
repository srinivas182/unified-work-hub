<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Money was paid to a supplier against an invoice (published event, Sprint R3).
 * `source` is hand, batch or bank; a bank payment came from a statement line the
 * books already posted, so the books skip it.
 */
final readonly class SupplierInvoicePaid
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $paymentId,
        public string $invoiceId,
        public ?string $supplierId,
        public ?string $supplierName,
        public ?string $invoiceNumber,
        public int $amountMinor,
        public string $currency,
        public string $paidOn,
        public ?string $reference,
        public string $source,
    ) {}
}
