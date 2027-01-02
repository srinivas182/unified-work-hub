<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Data\GroupSummary;
use App\Modules\Organisation\Data\NewGroup;
use App\Modules\Organisation\Events\GroupCreated;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Models\Group;
use App\Support\Mail\MailBrand;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class OrganisationService implements Organisations
{
    public function __construct(
        private TenantContextManager $tenancy,
        private SlugGenerator $slugs,
        private FilesystemFactory $files,
    ) {}

    public function wording(?string $companyId): array
    {
        $defaults = array_map(strval(...), (array) config('uwh.wording_terms'));
        $company = $companyId !== null ? Company::query()->find($companyId) : null;

        return array_merge($defaults, array_intersect_key($company->wording ?? [], $defaults));
    }

    public function mailBrand(?string $companyId = null): MailBrand
    {
        $group = $this->tenancy->current() !== null ? Group::query()->first() : null;
        if ($group === null) {
            return MailBrand::platform();
        }
        // A company's own look; for the group, its name with the founding company's logo and colour.
        $company = $companyId !== null ? Company::query()->find($companyId) : Company::query()->orderBy('created_at')->orderBy('id')->first();
        $logo = $company?->logo_path !== null ? $this->files->disk((string) config('uwh.branding.disk', 'brand'))->url($company->logo_path) : null;

        return new MailBrand(
            $companyId !== null && $company !== null ? $company->name : $group->name,
            $logo,
            $company?->brand_color,
        );
    }

    public function createGroup(NewGroup $group, callable $within): mixed
    {
        $groupId = (string) Str::uuid7();

        return DB::transaction(function () use ($group, $groupId, $within): mixed {
            $slug = $this->slugs->generate($group->companyName, $group->preferredSlug);
            $host = $slug.'.'.config('uwh.platform_domain');

            return $this->tenancy->run(new TenantContext($groupId), function () use ($group, $groupId, $slug, $host, $within): mixed {
                Group::create([
                    'id' => $groupId,
                    'name' => $group->groupName,
                    'slug' => $slug,
                    'status' => 'trial',
                    'cell' => (string) config('uwh.cell'),
                    'referral_code' => $group->referralCode,
                ]);

                // Routing entry (not tenant-owned). Its unique host index settles
                // any race for the same address.
                Domain::create([
                    'group_id' => $groupId,
                    'host' => $host,
                    'kind' => Domain::KIND_PLATFORM,
                    'is_primary' => true,
                    'verified_at' => now(),
                ]);

                $company = Company::create(['name' => $group->companyName]);

                DB::afterCommit(static fn () => event(new GroupCreated($groupId, $slug, $host)));

                return $within(new GroupSummary($groupId, $group->groupName, $slug, $host, [$company->id => $company->name]));
            });
        });
    }

    public function currentGroup(): ?GroupSummary
    {
        $group = Group::query()->first();
        if ($group === null) {
            return null;
        }

        $host = Domain::query()->where('group_id', $group->id)->whereNull('company_id')->where('is_primary', true)->value('host');

        return new GroupSummary(
            $group->id,
            $group->name,
            $group->slug,
            is_string($host) ? $host : $group->slug.'.'.config('uwh.platform_domain'),
            Company::query()->active()->orderBy('name')->pluck('name', 'id')->all(),
        );
    }

    public function companyHost(string $companyId): ?string
    {
        $groupId = $this->tenancy->current()?->groupId;
        if ($groupId === null) {
            return null;
        }

        $host = Domain::query()->where('group_id', $groupId)->where('company_id', $companyId)
            ->where('status', Domain::STATUS_ACTIVE)->where('is_primary', true)->value('host');

        return is_string($host) ? $host : null;
    }

    public function companyIds(): array
    {
        return array_values(array_map(strval(...), Company::query()->active()->orderBy('id')->pluck('id')->all()));
    }

    public function companyNames(): array
    {
        $names = [];
        foreach (Company::query()->active()->orderBy('name')->get(['id', 'name']) as $company) {
            $names[(string) $company->id] = (string) $company->name;
        }

        return $names;
    }

    public function groupIdsOnThisServer(): array
    {
        // The routing table is readable without a workspace, like the address lookup that uses it.
        return array_values(array_map('strval', Domain::query()->where('status', Domain::STATUS_ACTIVE)->distinct()->pluck('group_id')->all()));
    }
}
