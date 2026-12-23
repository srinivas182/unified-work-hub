<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Contracts;

/**
 * Time away (approved leave) on someone's calendar (Sprint 26B): an all-day
 * "Away" block that also goes to their own Outlook or Google calendar when
 * it's connected. No permission checks; the calling module decides.
 */
interface AwayTime
{
    /** @return string the calendar entry, to clear it later */
    public function markAway(?string $companyId, string $userId, string $title, string $fromDate, string $toDate): string;

    public function clearAway(string $eventId): void;
}
