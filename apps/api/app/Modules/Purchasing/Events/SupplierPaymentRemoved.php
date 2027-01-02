<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A payment marked by hand or from a bank batch was undone (published event, Sprint R3): the books reverse it. */
final readonly class SupplierPaymentRemoved
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $paymentId,
        public string $invoiceId,
    ) {}
}
