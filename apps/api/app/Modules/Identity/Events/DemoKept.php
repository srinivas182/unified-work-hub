<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

/** Someone kept their demo hub by adding their email (Sprint 30A). Raised in the workspace's context. */
final readonly class DemoKept
{
    public function __construct(public string $groupId, public string $userId) {}
}
