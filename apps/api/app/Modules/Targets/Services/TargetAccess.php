<?php

declare(strict_types=1);

namespace App\Modules\Targets\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Targets\Permissions;
use App\Support\Http\ProblemException;

final readonly class TargetAccess
{
    public function __construct(private Access $access) {}

    public function canManage(?string $companyId): bool
    {
        if ($companyId === null) {
            return $this->access->allowsGroupWide(Permissions::MANAGE);
        }

        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere(Permissions::MANAGE), true);
    }

    public function assertManage(?string $companyId): void
    {
        if (! $this->canManage($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $companyId === null
                ? 'Only group admins can set time targets for every company.'
                : 'You can’t set up time targets for this company.');
        }
    }

    /** @return list<string> companies whose rules you can see and change */
    public function manageable(): array
    {
        return array_values(array_filter($this->access->companiesWhere(Permissions::MANAGE), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    public function canManageGroup(): bool
    {
        return $this->access->allowsGroupWide(Permissions::MANAGE);
    }
}
