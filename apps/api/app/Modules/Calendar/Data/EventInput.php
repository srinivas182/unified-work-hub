<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Data;

use Carbon\CarbonImmutable;

/** A meeting or site visit to book or change. Null = leave as is (on change). */
final readonly class EventInput
{
    /**
     * @param  list<string>|null  $attendees
     * @param  list<array{name: string|null, email: string}>|null  $guests
     */
    public function __construct(
        public ?string $kind = null,
        public ?string $title = null,
        public ?CarbonImmutable $startsAt = null,
        public ?CarbonImmutable $endsAt = null,
        public ?bool $allDay = null,
        public ?string $location = null,
        public ?string $companyId = null,
        public ?string $jobId = null,
        public ?array $attendees = null,
        public ?array $guests = null,
    ) {}
}
