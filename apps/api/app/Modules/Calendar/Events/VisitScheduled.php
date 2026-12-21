<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A meeting or site visit was booked, moved or cancelled (ids and times only). */
final readonly class VisitScheduled
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $eventId,
        public ?string $jobId,
        public string $kind,
        public string $change, // booked, moved, cancelled
        public string $startsAt,
    ) {}
}
