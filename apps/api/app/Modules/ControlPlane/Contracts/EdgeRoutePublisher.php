<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Contracts;

/**
 * Publishes web address -> cell routes to the edge (Cloudflare Workers KV,
 * ADR-0016), so the edge can route without calling the control plane.
 */
interface EdgeRoutePublisher
{
    /** @param array{cell: string, group: string} $route */
    public function put(string $host, array $route): void;

    public function delete(string $host): void;
}
