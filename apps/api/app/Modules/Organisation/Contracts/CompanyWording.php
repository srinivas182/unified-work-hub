<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Contracts;

/** Changing a company's own words from another module (e.g. setup from a description). */
interface CompanyWording
{
    /**
     * Adds these words to the company's wording (other words stay). The
     * signed-in person must be allowed to change the company's branding.
     *
     * @param  array<string, string>  $terms  term key => word, e.g. job.singular => ticket
     */
    public function apply(string $companyId, array $terms): void;
}
