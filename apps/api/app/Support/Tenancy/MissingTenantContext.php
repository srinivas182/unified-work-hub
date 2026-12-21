<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use RuntimeException;

/**
 * Thrown when tenant-owned data is written without a tenant context. Reading
 * without context returns nothing (row-level security); writing must fail loudly.
 */
final class MissingTenantContext extends RuntimeException
{
    public static function forWrite(string $model): self
    {
        return new self("Cannot write {$model} without a tenant context.");
    }

    public static function forCompany(string $model): self
    {
        return new self("Cannot write {$model}: exactly one company must be in the tenant context, or company_id must be set explicitly.");
    }
}
