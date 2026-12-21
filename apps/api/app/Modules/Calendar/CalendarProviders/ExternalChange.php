<?php

declare(strict_types=1);

namespace App\Modules\Calendar\CalendarProviders;

use Carbon\CarbonImmutable;

/** An event added, changed or removed in someone's own calendar. */
final readonly class ExternalChange
{
    public function __construct(
        public string $externalId,
        public bool $cancelled,
        public ?string $title = null,
        public ?CarbonImmutable $startsAt = null,
        public ?CarbonImmutable $endsAt = null,
        public bool $allDay = false,
        public ?string $location = null,
    ) {}
}
