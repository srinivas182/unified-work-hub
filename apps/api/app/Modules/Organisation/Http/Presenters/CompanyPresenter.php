<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Presenters;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Services\CompanyService;

/** API shapes for companies, their branding and web addresses. */
final readonly class CompanyPresenter
{
    public function __construct(private CompanyService $companies) {}

    /**
     * Public branding: safe to show before anyone signs in.
     *
     * @return array<string, mixed>
     */
    public function branding(Company $company): array
    {
        return [
            'id' => $company->id,
            'name' => $company->name,
            'brand_color' => $company->brand_color,
            'logo_url' => $this->companies->logoUrl($company),
            'wording' => (object) $company->wording,
        ];
    }

    /**
     * @param  iterable<Domain>  $domains
     * @return array<string, mixed>
     */
    public function company(Company $company, iterable $domains = []): array
    {
        $addresses = [];
        foreach ($domains as $domain) {
            $addresses[] = self::domain($domain);
        }

        return [
            ...$this->branding($company),
            'legal_name' => $company->legal_name,
            'archived' => $company->archived_at !== null,
            'addresses' => $addresses,
        ];
    }

    /** @return array<string, mixed> */
    public static function domain(Domain $domain): array
    {
        return [
            'id' => $domain->id,
            'host' => $domain->host,
            'kind' => $domain->kind,
            'is_primary' => $domain->is_primary,
            'status' => $domain->status,
            'dns_records' => $domain->dns_records ?? [],
            'failure_reason' => $domain->failure_reason,
            'last_checked_at' => $domain->last_checked_at?->toIso8601String(),
        ];
    }
}
