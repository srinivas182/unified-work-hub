<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * The scope for background inbox work. A company mailbox sees its company;
 * the group's mailbox sees every company, because its conversations can be
 * handed to any company (ADR-0031) and later replies must still find them.
 */
final readonly class InboxContext
{
    public function __construct(private TenantContextManager $tenancy, private Organisations $organisations) {}

    public function for(string $groupId, ?string $companyId): TenantContext
    {
        if ($companyId !== null) {
            return new TenantContext($groupId, [$companyId]);
        }

        return new TenantContext($groupId, $this->tenancy->run(new TenantContext($groupId), fn (): array => $this->organisations->companyIds()));
    }
}
