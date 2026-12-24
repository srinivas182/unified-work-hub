<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Contracts;

/** Pausing a workspace from another module (Sprint 30A: demo hubs nobody kept). */
interface WorkspacePause
{
    /** @return bool false when the workspace isn't hosted here */
    public function pause(string $groupId, string $reason): bool;
}
