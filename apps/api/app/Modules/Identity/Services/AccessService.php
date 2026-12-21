<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Roles\EffectivePermissions;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

final readonly class AccessService implements Access
{
    public function __construct(
        private PermissionResolver $resolver,
        private TenantContextManager $tenancy,
        private AuthFactory $auth,
    ) {}

    public function companiesWhere(string $permission): array
    {
        $effective = $this->effective();

        return array_values(array_filter(
            $this->tenancy->current()->companyIds ?? [],
            static fn (string $id): bool => $effective->allows($permission, $id),
        ));
    }

    public function allowsGroupWide(string $permission): bool
    {
        $effective = $this->effective();

        return $effective->owner
            || in_array($permission, $effective->groupScoped, true)
            || in_array($permission, $effective->everywhere, true);
    }

    public function isGuestIn(string $companyId): bool
    {
        return $this->effective()->isGuestIn($companyId);
    }

    private function effective(): EffectivePermissions
    {
        $id = $this->auth->guard()->id();

        return $id === null ? EffectivePermissions::none() : $this->resolver->for((string) $id);
    }
}
