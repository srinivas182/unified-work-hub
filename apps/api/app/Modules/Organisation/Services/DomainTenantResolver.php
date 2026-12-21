<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Models\Domain;
use App\Support\Tenancy\HostTarget;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Resolves web addresses through the `domains` routing table, cached briefly.
 * Custom domains resolve only once they are active (ADR-0018).
 */
final readonly class DomainTenantResolver implements TenantResolver
{
    private const TTL_SECONDS = 60;

    public function __construct(private Cache $cache) {}

    public function resolve(string $host): ?HostTarget
    {
        $host = strtolower($host);

        /** @var array{g: string, c: string|null}|null $hit */
        $hit = $this->cache->remember(self::key($host), self::TTL_SECONDS, static function () use ($host): ?array {
            $domain = Domain::query()->where('host', $host)->where('status', Domain::STATUS_ACTIVE)->first();

            return $domain === null ? null : ['g' => $domain->group_id, 'c' => $domain->company_id];
        });

        return $hit === null ? null : new HostTarget($hit['g'], $hit['c']);
    }

    public function forget(string $host): void
    {
        $this->cache->forget(self::key(strtolower($host)));
    }

    private static function key(string $host): string
    {
        return 'tenant-host:'.$host;
    }
}
