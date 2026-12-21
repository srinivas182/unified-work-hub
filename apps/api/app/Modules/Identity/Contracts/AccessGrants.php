<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Support\Carbon;

/**
 * Sharing single records with guests (ADR-0020). A module that has shareable
 * records (jobs from Sprint 7) calls grant() when a client or supplier is
 * added, marks its table with `Rls::guestAware()`, and sets
 * `$guestGrantColumn` on its model. Guests then see only what was shared.
 */
interface AccessGrants
{
    /** @param string $resourceType `module.resource`, e.g. "work.job". */
    public function grant(string $userId, string $companyId, string $resourceType, string $resourceId, ?Carbon $expiresAt = null): void;

    public function revoke(string $userId, string $resourceType, string $resourceId): void;

    /**
     * People a record is shared with.
     *
     * @return list<string>
     */
    public function holders(string $resourceType, string $resourceId): array;
}
