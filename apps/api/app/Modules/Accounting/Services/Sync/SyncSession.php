<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Sync;

/** A signed-in session with one organisation in the other system. */
final readonly class SyncSession
{
    public function __construct(public string $accessToken, public string $tenantId) {}
}
