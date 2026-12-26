<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Contracts;

use App\Support\Http\ProblemException;

/**
 * What must be true before a cell holds real personal information (Sprint 48A,
 * ADR-0139, POPIA sections 19 to 22 and 72). Published for HQ.
 */
interface Safeguards
{
    /**
     * The checklist for one cell: what each safeguard is, why it matters, and who confirmed it.
     *
     * @return array{cell: string, region: string, in_country: bool, complete: bool, done: int, total: int, items: list<array{key: string, label: string, why: string, done: bool, note: string|null, confirmed_by: string|null, confirmed_at: string|null}>}
     */
    public function checklist(string $cellId): array;

    /** Confirms one safeguard with a note of the evidence (where the signed agreement is, for example). */
    public function confirm(string $cellId, string $key, string $note, string $by): void;

    /** Takes a confirmation back. */
    public function withdraw(string $cellId, string $key): void;

    /** Whether every safeguard for the cell is confirmed. */
    public function complete(string $cellId): bool;

    /**
     * Moves a workspace between set-up, ready for real information and live. Ready and live
     * need the workspace's cell to have every safeguard confirmed.
     *
     * @throws ProblemException when safeguards are missing or the cell can't be reached
     */
    public function setStage(string $groupId, string $stage): void;
}
