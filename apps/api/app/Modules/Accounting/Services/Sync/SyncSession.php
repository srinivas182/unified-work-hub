<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Sync;

/**
 * A signed-in session with one organisation in the other system.
 *
 * @phpstan-import-type Keys from AccountingProvider
 */
final readonly class SyncSession
{
    /** @param  Keys  $keys  the group's app keys */
    public function __construct(public string $accessToken, public string $tenantId, public array $keys) {}
}
