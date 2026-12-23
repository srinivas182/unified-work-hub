<?php

declare(strict_types=1);

namespace App\Modules\Targets\Contracts;

/**
 * Other modules can set a job's time targets, for example from a client's
 * support contract (Sprint 28C). Implementations are tagged
 * `uwh.target-overrides`; the first one with an answer wins, and the matching
 * rule still decides pausing and escalation.
 */
interface TargetOverrides
{
    /** @return array{respond: int|null, resolve: int|null}|null minutes, or null when it has nothing to say */
    public function minutesFor(string $jobId): ?array;
}
