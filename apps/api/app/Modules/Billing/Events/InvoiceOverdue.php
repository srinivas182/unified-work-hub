<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** An issued invoice passed its due date with money still owed (published event, R4: workflows can start from it). */
final readonly class InvoiceOverdue
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $invoiceId,
        public string $number,
        public int $owedMinor,
        public ?string $clientName,
    ) {}
}
