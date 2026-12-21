<?php

declare(strict_types=1);

namespace App\Modules\Calendar\CalendarProviders;

use Carbon\CarbonInterface;

/** What we put in someone's own calendar. */
final readonly class EventPayload
{
    public function __construct(
        public string $title,
        public CarbonInterface $startsAt,
        public CarbonInterface $endsAt,
        public bool $allDay,
        public ?string $location,
        public string $description,
    ) {}

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->title, $this->startsAt->toIso8601String(), $this->endsAt->toIso8601String(), $this->allDay, $this->location, $this->description], JSON_THROW_ON_ERROR));
    }
}
