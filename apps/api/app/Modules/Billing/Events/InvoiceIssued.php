<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An invoice or credit note was issued (published event, Sprint 22C). The
 * ledger (Sprint 32) posts from it; credit notes carry a negative total.
 */
final readonly class InvoiceIssued
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $invoiceId,
        public string $kind,
        public string $number,
        public string $issuedOn,
        public ?string $clientId,
        public int $netMinor,
        public int $vatMinor,
        public int $totalMinor,
    ) {}
}
