<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Contracts;

/** Talks to every cell at once (signed internal calls, ADR-0015). */
interface Cells
{
    /**
     * Sends the same PUT to every active cell. A cell that doesn't answer is
     * listed, not fatal: cells also fetch on a schedule.
     *
     * @param  array<string, mixed>  $body
     * @return array{reached: int, failed: list<string>}
     */
    public function putToAll(string $path, array $body): array;

    /**
     * Cells serving customers, with where to reach them (Sprint 31B: the status page checks each).
     *
     * @return list<array{key: string, region: string, origin_url: string}>
     */
    public function serving(): array;
}
