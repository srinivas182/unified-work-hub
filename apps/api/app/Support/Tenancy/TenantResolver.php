<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * Maps a web address to the group it belongs to in this cell. Implemented by
 * the Organisation module (its `domains` table).
 */
interface TenantResolver
{
    /** The group id for a web address, or null if this cell does not serve it. */
    public function groupForHost(string $host): ?string;
}
