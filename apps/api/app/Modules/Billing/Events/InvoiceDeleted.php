<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A draft invoice was removed (published event): anything billed on it can be billed again. */
final readonly class InvoiceDeleted
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $companyId, public string $invoiceId) {}
}
