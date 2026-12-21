<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use Illuminate\Support\Facades\Log;

/** Development and tests: logs routes instead of publishing them. */
final class LogEdgeRoutePublisher implements EdgeRoutePublisher
{
    public function put(string $host, array $route): void
    {
        Log::info('edge.route.put', ['host' => $host, ...$route]);
    }

    public function delete(string $host): void
    {
        Log::info('edge.route.delete', ['host' => $host]);
    }
}
