<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\BusinessDetails;
use App\Modules\Billing\Contracts\BusinessDirectory;
use App\Modules\Organisation\Contracts\Organisations;

final readonly class BusinessLookup implements BusinessDirectory
{
    public function __construct(private BillingSettings $settings, private Organisations $organisations) {}

    public function details(string $companyId): BusinessDetails
    {
        $s = $this->settings->for($companyId);

        return new BusinessDetails($s->legal_name ?? $this->organisations->mailBrand($companyId)->name, $s->registration_number, (bool) $s->vat_registered,
            $s->vat_number, $s->address, $s->email, $s->phone);
    }
}
