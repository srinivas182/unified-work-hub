<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Http\Presenters\CompanyPresenter;
use App\Modules\Organisation\Http\Requests\BrandingInput;
use App\Modules\Organisation\Http\Requests\CompanyInput;
use App\Modules\Organisation\Http\Requests\LogoInput;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Permissions;
use App\Modules\Organisation\Services\CompanyService;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** Companies in the group, with their branding and web addresses. */
final readonly class CompanyController
{
    public function __construct(
        private CompanyService $companies,
        private CompanyPresenter $presenter,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * Companies.
     *
     * The companies you can see. Group owners and admins also see archived ones.
     * `wording_terms` lists the terms a company can rename, with their defaults.
     *
     * @response array{data: list<array<string, mixed>>, wording_terms: array<string, string>, wording_presets: array<string, array{name: string, terms: array<string, string>}>}
     */
    public function index(): JsonResponse
    {
        $context = $this->tenancy->current();
        $query = Company::query()->orderBy('name');
        if (! Gate::allows(Permissions::GROUP_MANAGE)) {
            $query->active()->whereIn('id', $context->companyIds ?? []);
        }
        $companies = $query->get();

        $domains = Domain::query()->where('group_id', $context?->groupId)->whereIn('company_id', $companies->modelKeys())
            ->orderByDesc('is_primary')->orderBy('host')->get()->groupBy('company_id');

        return response()->json([
            'data' => $companies->map(fn (Company $c): array => $this->presenter->company($c, $domains->get($c->id, collect())))->values()->all(),
            'wording_terms' => (object) config('uwh.wording_terms'),
            'wording_presets' => (object) config('uwh.wording_presets'),
        ]);
    }

    /** Add a company (group owners and admins). */
    public function store(CompanyInput $request): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);
        $company = $this->companies->create($request->string('name')->trim()->value());

        return response()->json(['data' => $this->presenter->company($company, $this->domains($company))], 201);
    }

    /** Change a company's name. */
    public function update(CompanyInput $request, string $company): JsonResponse
    {
        $model = $this->authorised($company, Permissions::COMPANY_MANAGE);
        $legal = $request->input('legal_name');
        $this->companies->rename($model, $request->string('name')->trim()->value(), is_string($legal) ? trim($legal) : null);

        return response()->json(['data' => $this->presenter->company($model, $this->domains($model))]);
    }

    /** Archive a company (group owners and admins). Its web addresses stop working. */
    public function archive(string $company): JsonResponse
    {
        Gate::authorize(Permissions::GROUP_MANAGE);
        $model = Company::query()->active()->findOrFail($company);
        $this->companies->archive($model);

        return response()->json(['status' => 'archived']);
    }

    /**
     * Change branding.
     *
     * Brand colour and renamed terms. Leave a term blank to use the default.
     */
    public function branding(BrandingInput $request, string $company): JsonResponse
    {
        $model = $this->companies->updateBranding($this->authorised($company, Permissions::BRANDING_MANAGE), $request->brandColor(), $request->wording());

        return response()->json(['data' => $this->presenter->company($model, $this->domains($model))]);
    }

    /**
     * Upload a logo.
     *
     * PNG, JPEG or WebP up to 2 MB. Stored as a cleaned PNG up to 512 pixels.
     */
    public function storeLogo(LogoInput $request, string $company): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('logo');
        $model = $this->companies->storeLogo($this->authorised($company, Permissions::BRANDING_MANAGE), $file);

        return response()->json(['data' => $this->presenter->company($model, $this->domains($model))]);
    }

    /** Remove the logo. */
    public function destroyLogo(string $company): JsonResponse
    {
        $model = $this->companies->removeLogo($this->authorised($company, Permissions::BRANDING_MANAGE));

        return response()->json(['data' => $this->presenter->company($model, $this->domains($model))]);
    }

    private function authorised(string $id, string $permission): Company
    {
        Gate::authorize($permission, $id);

        return Company::query()->active()->findOrFail($id);
    }

    /** @return Collection<int, Domain> */
    private function domains(Company $company): Collection
    {
        return Domain::query()->where('group_id', $company->group_id)->where('company_id', $company->id)
            ->orderByDesc('is_primary')->orderBy('host')->get();
    }
}
