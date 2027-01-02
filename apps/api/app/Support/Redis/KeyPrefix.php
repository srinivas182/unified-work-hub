<?php

declare(strict_types=1);

namespace App\Support\Redis;

use Illuminate\Support\Str;

/**
 * The prefix on every Redis key (queues, cache, locks, rate limits).
 *
 * A cell and the control plane can share one Redis server (the single-host test server does).
 * With the same prefix they'd share the "default" queue, and each worker would pick up the other's
 * jobs and fail them (HQ classes aren't bound in a cell; a cell's tables don't exist in HQ's database).
 * So the control plane gets its own prefix. A cell keeps the original one, so jobs already waiting
 * in a running cell aren't lost when this ships.
 */
final class KeyPrefix
{
    public static function for(?string $appName, ?string $role): string
    {
        $base = Str::slug($appName !== null && $appName !== '' ? $appName : 'laravel');

        return $role === 'control-plane' ? $base.'-hq-database-' : $base.'-database-';
    }
}
