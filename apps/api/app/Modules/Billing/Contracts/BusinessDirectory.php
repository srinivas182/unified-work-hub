<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** The details a company keeps under Quote and invoice details, for other modules' paper (purchase orders, supplier invoices). */
interface BusinessDirectory
{
    /** Call inside the workspace's context. The name falls back to the company's name. */
    public function details(string $companyId): BusinessDetails;
}
