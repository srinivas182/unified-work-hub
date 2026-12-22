<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Contracts\CompanyWording;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Permissions;
use Illuminate\Support\Facades\Gate;

final readonly class WordingForModules implements CompanyWording
{
    public function __construct(private CompanyService $companies) {}

    public function apply(string $companyId, array $terms): void
    {
        Gate::authorize(Permissions::BRANDING_MANAGE, $companyId);
        $company = Company::query()->active()->findOrFail($companyId);
        $this->companies->updateBranding($company, $company->brand_color, array_merge($company->wording ?? [], $terms));
    }
}
