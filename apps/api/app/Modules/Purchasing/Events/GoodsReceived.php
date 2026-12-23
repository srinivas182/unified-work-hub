<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Goods arrived against a purchase order (published event): for job costs and matching the supplier's invoice. */
final readonly class GoodsReceived
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $orderId,
        public string $receiptId,
        public ?string $jobId,
        public int $valueMinor,
        public string $receivedOn,
        public bool $complete,
    ) {}
}
