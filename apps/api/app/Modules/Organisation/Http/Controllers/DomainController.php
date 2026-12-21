<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Http\Presenters\CompanyPresenter;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Permissions;
use App\Modules\Organisation\Services\CustomDomainService;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A company's web addresses. `domains` isn't under row-level security (it is
 * read before the tenant is known), so every query here filters by the
 * current group explicitly.
 */
final readonly class DomainController
{
    public function __construct(
        private CustomDomainService $domains,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * Add your own domain.
     *
     * Returns the DNS records to add at your domain provider. HTTPS is set up
     * automatically once they're in place.
     */
    public function store(Request $request, string $company): JsonResponse
    {
        Gate::authorize(Permissions::DOMAIN_MANAGE, $company);
        $request->validate(['host' => ['required', 'string', 'max:253']]);
        $model = Company::query()->active()->findOrFail($company);

        $domain = $this->domains->add($model, $request->string('host')->value());

        return response()->json(['data' => CompanyPresenter::domain($domain)], 201);
    }

    /** Check a domain again. */
    public function check(string $domain): JsonResponse
    {
        $model = $this->find($domain);

        return response()->json(['data' => CompanyPresenter::domain($this->domains->refresh($model))]);
    }

    /** Remove your own domain. The company keeps its free address. */
    public function destroy(string $domain): JsonResponse
    {
        $this->domains->remove($this->find($domain));

        return response()->json(['status' => 'removed']);
    }

    private function find(string $id): Domain
    {
        $domain = Domain::query()
            ->where('group_id', $this->tenancy->current()?->groupId)
            ->whereNotNull('company_id')
            ->findOrFail($id);
        Gate::authorize(Permissions::DOMAIN_MANAGE, (string) $domain->company_id);

        return $domain;
    }
}
