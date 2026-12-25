<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A workspace now lives in another cell (Sprint 47A-2, ADR-0134). */
final class GroupMoved
{
    use Dispatchable;

    /** @param array<string, int> $tables */
    public function __construct(public string $moveId, public string $groupId, public string $fromCell, public string $toCell, public array $tables) {}
}
