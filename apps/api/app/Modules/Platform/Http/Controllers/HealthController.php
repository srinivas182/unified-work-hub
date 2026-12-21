<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Services\HealthCheck;
use Illuminate\Http\JsonResponse;

final class HealthController
{
    /**
     * Service health.
     *
     * Reports whether the API and its dependencies are healthy. Returns 503 when
     * any dependency check fails, so load balancers stop routing traffic here.
     *
     * @unauthenticated
     *
     * @response array{status: 'ok'|'degraded', version: string, checks: array<string, 'ok'|'failed'>}
     */
    public function __invoke(HealthCheck $health): JsonResponse
    {
        $result = $health->run();

        return response()->json($result, $result['status'] === 'ok' ? 200 : 503);
    }

    /**
     * Background work health.
     *
     * Whether the scheduler is running and the queue is keeping up. For
     * uptime monitoring, not load balancers.
     *
     * @unauthenticated
     *
     * @response array{status: 'ok'|'degraded', checks: array<string, 'ok'|'failed'>, queue_size: int|null}
     */
    public function background(HealthCheck $health): JsonResponse
    {
        $result = $health->background();

        return response()->json($result, $result['status'] === 'ok' ? 200 : 503);
    }
}
