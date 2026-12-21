<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Published questions about the signed-in person's access (ADR-0020), for
 * lists that span companies. Single checks use Laravel's gate instead:
 * `Gate::allows('module.resource.action', $companyId)`.
 */
interface Access
{
    /**
     * Visible companies where the person holds this permission.
     *
     * @return list<string>
     */
    public function companiesWhere(string $permission): array;

    /** Holds the permission group-wide (a group-level role), so group-wide records are in scope too. */
    public function allowsGroupWide(string $permission): bool;

    /** Is the person only a guest in this company? */
    public function isGuestIn(string $companyId): bool;
}
