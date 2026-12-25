<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Contracts;

/** Moving a workspace between cells (Sprint 47A-2, ADR-0134). Published for HQ. */
interface GroupMoves
{
    /**
     * Checks the move can happen and queues it.
     *
     * @return array<string, mixed>
     */
    public function start(string $groupId, string $toCellId, string $requestedBy): array;

    /** @return list<array<string, mixed>> the workspace's moves, newest first */
    public function forGroup(string $groupId): array;

    /** @return list<array{id: string, key: string, kind: string, dedicated_group_id: string|null}> cells this workspace could move to */
    public function destinations(string $groupId): array;
}
