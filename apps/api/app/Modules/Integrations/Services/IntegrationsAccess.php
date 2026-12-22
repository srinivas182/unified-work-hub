<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Services;

use App\Modules\Identity\Contracts\Access;
use App\Modules\Integrations\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Who may see and change connections, on top of row-level security: a
 * company's connections need the permission in that company; the group's
 * (company null) need it group-wide. Guests never see them.
 */
final readonly class IntegrationsAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function userId(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function email(): ?string
    {
        $user = $this->auth->guard()->user();
        $email = $user instanceof Model ? $user->getAttribute('email') : null;

        return is_string($email) && $email !== '' ? $email : null;
    }

    public function can(string $permission, ?string $companyId): bool
    {
        if ($companyId === null) {
            return $this->access->allowsGroupWide($permission);
        }

        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    /** Seeing needs view or manage. */
    public function canSee(?string $companyId): bool
    {
        return $this->can(Permissions::VIEW, $companyId) || $this->can(Permissions::MANAGE, $companyId);
    }

    public function assertManage(?string $companyId): void
    {
        if (! $this->can(Permissions::MANAGE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $companyId === null
                ? 'Only people who manage connections for the whole group can connect things for every company.'
                : 'You don’t have permission to connect things for this company.');
        }
    }

    /** @return list<string> companies the person may see connections for */
    public function visibleCompanies(): array
    {
        return array_values(array_unique(array_merge($this->access->companiesWhere(Permissions::VIEW), $this->access->companiesWhere(Permissions::MANAGE))));
    }

    /** @return list<string> */
    public function managedCompanies(): array
    {
        return $this->access->companiesWhere(Permissions::MANAGE);
    }

    public function seesGroup(): bool
    {
        return $this->access->allowsGroupWide(Permissions::VIEW) || $this->access->allowsGroupWide(Permissions::MANAGE);
    }
}
