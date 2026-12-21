<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Models\Domain;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Contracts\Cache\Repository as Cache;

/** Resolves web addresses through the `domains` routing table, cached briefly. */
final readonly class DomainTenantResolver implements TenantResolver
{
    public function __construct(private Cache $cache) {}

    public function groupForHost(string $host): ?string
    {
        $host = strtolower($host);

        /** @var string|null */
        return $this->cache->remember(
            'tenant-host:'.$host,
            60,
            static fn (): ?string => Domain::query()->where('host', $host)->value('group_id'),
        );
    }
}
