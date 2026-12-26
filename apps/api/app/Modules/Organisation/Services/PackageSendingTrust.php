<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Models\Entitlement;
use App\Support\Security\SendingTrust;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * Daily email limits by package (Sprint 54B, ADR-0152): a paying workspace
 * gets the full allowance; trials, demos, unpaid and package-less ones get
 * the new limit.
 * HQ can set a workspace's own number (`email_daily_limit` on its package).
 */
final readonly class PackageSendingTrust implements SendingTrust
{
    public function __construct(private TenantContextManager $tenancy) {}

    public function dailyEmailLimit(string $groupId): int
    {
        $e = $this->tenancy->run(new TenantContext($groupId), fn (): ?Entitlement => Entitlement::query()->first());
        $own = $e !== null ? ($e->limits['email_daily_limit'] ?? null) : null;
        if (is_int($own) && $own > 0) {
            return $own;
        }

        return $e !== null && $e->status === 'active'
            ? (int) config('uwh.sending.daily_limit', 5000)
            : (int) config('uwh.sending.new_daily_limit', 300);
    }
}
