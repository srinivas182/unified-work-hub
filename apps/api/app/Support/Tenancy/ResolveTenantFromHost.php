<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Establishes the group for a request from its web address (route middleware
 * `tenant`). In production the signed edge header must also be present and
 * agree with the lookup, so traffic that bypasses Cloudflare is rejected.
 */
final readonly class ResolveTenantFromHost
{
    public function __construct(
        private TenantResolver $resolver,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $target = $this->resolver->resolve($host);

        if ($target === null) {
            throw new NotFoundHttpException('Unknown workspace address.');
        }
        $groupId = $target->groupId;

        if ((bool) config('uwh.edge.require_signature')) {
            $this->assertSignedByEdge($request, $groupId, $host);
        }

        $this->tenancy->set(new TenantContext($groupId));
        $request->attributes->set('uwh.group_id', $groupId);
        // Set when the address is a company's own; null for the group's address.
        $request->attributes->set('uwh.company_id', $target->companyId);

        return $next($request);
    }

    private function assertSignedByEdge(Request $request, string $groupId, string $host): void
    {
        $key = (string) config('uwh.edge.key');
        $header = (string) $request->header((string) config('uwh.edge.header'), '');
        $edge = $key !== '' && $header !== ''
            ? EdgeTenantHeader::verify($header, $key, time(), (int) config('uwh.edge.max_age_seconds'))
            : null;

        // Same response as an unknown address: reveal nothing to direct callers.
        if ($edge === null || $edge->groupId !== $groupId || $edge->host !== $host || $edge->cell !== config('uwh.cell')) {
            throw new NotFoundHttpException('Unknown workspace address.');
        }
    }
}
