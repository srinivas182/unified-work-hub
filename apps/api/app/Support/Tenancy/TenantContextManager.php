<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Database\Connection;

/**
 * Holds the current tenant context and mirrors it into PostgreSQL session
 * settings that row-level security policies read (`app.group_id`,
 * `app.company_ids`, `app.user_id`, and for guests `app.guest_company_ids`
 * and `app.grant_ids`).
 *
 * Settings are applied at session level so they cover every statement in the
 * request, and are always cleared at the end of a request or job
 * (ClearTenantContext middleware and queue hooks). With long-lived workers
 * (Octane, queues) a forgotten clear would leak context, so clearing also runs
 * before a new context is applied.
 */
final class TenantContextManager
{
    private ?TenantContext $current = null;

    public function __construct(private readonly Connection $connection) {}

    public function current(): ?TenantContext
    {
        return $this->current;
    }

    public function has(): bool
    {
        return $this->current !== null;
    }

    public function set(TenantContext $context): void
    {
        $this->current = $context;
        $this->apply(
            $context->groupId,
            implode(',', $context->companyIds),
            $context->userId ?? '',
            implode(',', $context->guestCompanyIds),
            implode(',', $context->grantIds),
        );
    }

    public function clear(): void
    {
        $this->current = null;
        $this->apply('', '', '', '', '');
    }

    /**
     * Runs a callback within a tenant context, restoring the previous one after.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(TenantContext $context, Closure $callback): mixed
    {
        $previous = $this->current;
        $this->set($context);

        try {
            return $callback();
        } finally {
            $previous !== null ? $this->set($previous) : $this->clear();
        }
    }

    private function apply(string $groupId, string $companyIds, string $userId, string $guestCompanyIds, string $grantIds): void
    {
        if ($this->connection->getDriverName() !== 'pgsql') {
            return;
        }

        // Parameterised set_config: values are never interpolated into SQL.
        $this->connection->select(
            'select set_config(\'app.group_id\', ?, false), set_config(\'app.company_ids\', ?, false), set_config(\'app.user_id\', ?, false),'
            .' set_config(\'app.guest_company_ids\', ?, false), set_config(\'app.grant_ids\', ?, false)',
            [$groupId, $companyIds, $userId, $guestCompanyIds, $grantIds],
        );
    }
}
