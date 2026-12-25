<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Services;

use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Models\Group;
use App\Support\Tenancy\HostTarget;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Resolves web addresses through the `domains` routing table, cached briefly.
 * Custom domains resolve only once they are active (ADR-0018).
 */
final readonly class DomainTenantResolver implements TenantResolver
{
    private const TTL_SECONDS = 60;

    public function __construct(private Cache $cache, private TenantContextManager $tenancy) {}

    public function resolve(string $host): ?HostTarget
    {
        $host = strtolower($host);

        /** @var array{g: string, c: string|null, s?: bool, q?: bool, m?: string|null}|null $hit */
        $hit = $this->cache->remember(self::key($host), self::TTL_SECONDS, function () use ($host): ?array {
            $domain = Domain::query()->where('host', $host)->where('status', Domain::STATUS_ACTIVE)->first();
            if ($domain === null) {
                return null;
            }
            // groups has row-level security: read it as that group.
            [$status, $move] = $this->tenancy->run(new TenantContext($domain->group_id), static function (): array {
                $g = Group::query()->first(['status', 'move_state']);

                return [$g?->status, $g?->move_state];
            });

            return ['g' => $domain->group_id, 'c' => $domain->company_id, 's' => $status === Group::STATUS_SUSPENDED, 'q' => $status === Group::STATUS_QUARANTINED, 'm' => $move];
        });

        return $hit === null ? null : new HostTarget($hit['g'], $hit['c'], $hit['s'] ?? false, $hit['q'] ?? false, $hit['m'] ?? null);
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
