<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guarantees no tenant context survives a request: cleared before the request
 * (defence against a leak from a previous request on a long-lived worker) and
 * again after the response is sent.
 */
final readonly class ClearTenantContext
{
    public function __construct(private TenantContextManager $tenancy) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->tenancy->clear();

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->tenancy->clear();
    }
}
