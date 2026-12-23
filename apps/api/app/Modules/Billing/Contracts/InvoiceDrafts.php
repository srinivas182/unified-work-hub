<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** Other modules starting a draft invoice for a person to check and send (Sprint 24C: billable hours). */
interface InvoiceDrafts
{
    /**
     * Starts a draft invoice with these lines; the signed-in person must be allowed to write invoices.
     * Lines: description, quantity_milli, unit, unit_price_minor (prices as the company's settings say).
     *
     * @param  list<array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int}>  $lines
     * @return array{id: string, number: string|null}
     */
    public function draft(string $companyId, ?string $clientId, string $title, array $lines): array;

    /** Whether the signed-in person may write invoices for the company. */
    public function canWrite(string $companyId): bool;
}
