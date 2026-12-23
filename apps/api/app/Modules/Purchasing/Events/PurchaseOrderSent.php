<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A purchase order went to the supplier: money committed, for job budgets (published event). */
final readonly class PurchaseOrderSent
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $orderId,
        public string $number,
        public ?string $jobId,
        public int $totalMinor,
    ) {}
}
