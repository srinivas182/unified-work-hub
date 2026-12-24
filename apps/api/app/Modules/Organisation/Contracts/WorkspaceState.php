<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Contracts;

/** Whether HQ has quarantined a workspace (Sprint 31C), for modules that send or run things in the background. */
interface WorkspaceState
{
    public function quarantined(string $groupId): bool;
}
