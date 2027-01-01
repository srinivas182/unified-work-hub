<?php

declare(strict_types=1);

namespace App\Modules\Platform\Services;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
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
    public const HEARTBEAT_KEY = 'uwh:scheduler:heartbeat';

    public function __construct(
        private ConnectionInterface $database,
        private Cache $cache,
        private QueueFactory $queues,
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
     * Background work: the scheduler is running and the queue isn't backing up.
     * Kept apart from run() so a slow queue alerts us without taking the API
     * out of the load balancer.
     *
     * @return array{status: 'ok'|'degraded', checks: array<string, 'ok'|'failed'>, queue_size: int|null}
     */
    public function background(): array
    {
        $size = null;
        $checks = [
            'scheduler' => $this->check(function (): bool {
                $beat = $this->cache->get(self::HEARTBEAT_KEY); // text from Redis, a number from the array cache

                return is_numeric($beat) && time() - (int) $beat <= (int) config('uwh.health.scheduler_stale_seconds', 300);
            }),
            'queue' => $this->check(function () use (&$size): bool {
                $size = $this->queues->connection()->size();

                return $size <= (int) config('uwh.health.queue_backlog_max', 1000);
            }),
        ];

        return ['status' => in_array('failed', $checks, true) ? 'degraded' : 'ok', 'checks' => $checks, 'queue_size' => $size];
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
