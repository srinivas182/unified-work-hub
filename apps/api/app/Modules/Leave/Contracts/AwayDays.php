<?php

declare(strict_types=1);

namespace App\Modules\Leave\Contracts;

/**
 * Who is on approved leave on a day (Sprint 42A, ADR-0118), so a dispatcher
 * doesn't book a visit for someone who's away. No permission checks: the
 * caller already decides who it may plan for, and only "away" is told.
 */
interface AwayDays
{
    /**
     * @param  list<string>  $userIds
     * @return list<string> the ones away on that day
     */
    public function awayOn(array $userIds, string $date): array;
}
