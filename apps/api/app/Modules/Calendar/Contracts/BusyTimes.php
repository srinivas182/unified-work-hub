<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Contracts;

/**
 * When people are busy on the calendar (Sprint 43A, ADR-0121): meetings,
 * site visits, time away and events from their own Outlook or Google
 * calendar, without what they are. No permission checks; the caller decides.
 */
interface BusyTimes
{
    /**
     * @param  list<string>  $userIds
     * @param  list<string>  $exceptEventIds  entries to leave out (the booking being moved)
     * @return array<string, list<array{0: \DateTimeInterface, 1: \DateTimeInterface}>> user id => busy [from, to) intervals
     */
    public function busy(array $userIds, \DateTimeInterface $from, \DateTimeInterface $to, array $exceptEventIds = []): array;
}
