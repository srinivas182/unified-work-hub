<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A person confirmed a supplier invoice (published event): money owed to a supplier, with input VAT, for the books and job costs. */
final readonly class SupplierInvoiceConfirmed
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $invoiceId,
        public ?string $supplierId,
        public ?string $orderId,
        public string $invoiceDate,
        public int $subtotalMinor,
        public int $vatMinor,
        public int $totalMinor,
    ) {}
}
