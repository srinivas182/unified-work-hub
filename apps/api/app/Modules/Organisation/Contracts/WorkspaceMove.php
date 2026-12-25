<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Contracts;

/**
 * A workspace moving between cells (Sprint 47A-2, ADR-0134). Published for
 * the Platform module, which copies the data; the group record stays
 * Organisation's.
 */
interface WorkspaceMove
{
    /** Read-only while it's copied. @return bool false when the group isn't in this cell */
    public function freeze(string $groupId): bool;

    /** The move was called off: back to normal. */
    public function unfreeze(string $groupId): void;

    /** It now lives in another cell: requests that still come here are told to reload. */
    public function markMoved(string $groupId): void;

    /** It arrived in this cell: back to normal here. */
    public function arrived(string $groupId): void;
}
