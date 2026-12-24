<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A payment recorded by hand was removed (Sprint 32C: the books reverse it). */
final readonly class PaymentRemoved
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $companyId, public string $invoiceId, public string $paymentId, public int $amountMinor) {}
}
