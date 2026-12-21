<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

/**
 * Maps a web address to what it points at in this cell. Implemented by the
 * Organisation module (its `domains` table). Only active addresses resolve.
 */
interface TenantResolver
{
    public function resolve(string $host): ?HostTarget;

    /** Drops any cached answer for a web address (after it changes). */
    public function forget(string $host): void;
}
