<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks the API's critical dependencies. Used by load balancers, Kubernetes
 * probes and monitoring. Never exposes error details: failures are logged by
 * the caller's monitoring, and the response only says which check failed.
 */
final readonly class HealthCheck
{
    public function __construct(
        private ConnectionInterface $database,
        private Cache $cache,
    ) {}

    /**
     * @return array{status: 'ok'|'degraded', version: string, checks: array<string, 'ok'|'failed'>}
     */
    public function run(): array
    {
        $checks = [
            'database' => $this->check(fn (): bool => $this->database->selectOne('select 1 as ok')?->ok === 1),
            'cache' => $this->check(function (): bool {
                $key = 'health:'.Str::random(8);
                $this->cache->put($key, 'ok', 5);
                $ok = $this->cache->get($key) === 'ok';
                $this->cache->forget($key);

                return $ok;
            }),
        ];

        return [
            'status' => in_array('failed', $checks, true) ? 'degraded' : 'ok',
            'version' => (string) config('app.version'),
            'checks' => $checks,
        ];
    }

    /**
     * @param  callable(): bool  $probe
     * @return 'ok'|'failed'
     */
    private function check(callable $probe): string
    {
        try {
            return $probe() ? 'ok' : 'failed';
        } catch (Throwable $e) {
            report($e);

            return 'failed';
        }
    }
}
