<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Contracts;

/**
 * A field visit on the technician's calendar (Sprint 42A, ADR-0118): a site
 * visit entry linked to the job, which also goes to their own Outlook or
 * Google calendar when it's connected. No permission checks; the calling
 * module decides.
 */
interface VisitTime
{
    /** Puts the visit on the calendar, or moves the entry it already has. Returns the entry's id. `kind` is site_visit or meeting (an appointment at the office, Sprint 43A). */
    public function book(?string $eventId, string $companyId, string $userId, string $title, \DateTimeInterface $startsAt, \DateTimeInterface $endsAt, ?string $location, string $jobId, string $kind = 'site_visit'): string;

    public function cancel(string $eventId): void;
}
