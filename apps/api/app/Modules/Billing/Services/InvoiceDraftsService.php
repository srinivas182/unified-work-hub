<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\InvoiceDrafts;
use App\Modules\Billing\Permissions;

/** Draft invoices for other modules (Sprint 24C). */
final readonly class InvoiceDraftsService implements InvoiceDrafts
{
    public function __construct(private Invoices $invoices, private BillingAccess $access) {}

    public function draft(string $companyId, ?string $clientId, string $title, array $lines): array
    {
        return $this->invoices->draftFor($companyId, $clientId, $title, $lines);
    }

    public function canWrite(string $companyId): bool
    {
        return $this->access->can(Permissions::MANAGE, $companyId);
    }
}
