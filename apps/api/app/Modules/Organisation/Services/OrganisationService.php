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
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class OrganisationService implements Organisations
{
    public function __construct(
        private TenantContextManager $tenancy,
        private SlugGenerator $slugs,
    ) {}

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
}
