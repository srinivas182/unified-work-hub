<?php

declare(strict_types=1);

namespace App\Support\Ai;

/**
 * A workspace's AI credits (R2, ADR-0168): each request to the AI uses one.
 * Implemented in the workspace's cell (Organisation module); outside a
 * workspace (HQ, the public website) there is no allowance.
 */
interface AiAllowance
{
    /** Takes one credit for this workspace, or refuses (402) with how to get more. */
    public function spend(string $groupId): void;
}
