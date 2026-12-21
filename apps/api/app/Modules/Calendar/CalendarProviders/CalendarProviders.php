<?php

declare(strict_types=1);

namespace App\Modules\Calendar\CalendarProviders;

use App\Support\Http\ProblemException;

final readonly class CalendarProviders
{
    /** @var array<string, CalendarProvider> */
    private array $providers;

    public function __construct(MicrosoftCalendar $microsoft, GoogleCalendar $google)
    {
        $this->providers = [$microsoft->key() => $microsoft, $google->key() => $google];
    }

    public function get(string $key): CalendarProvider
    {
        return $this->providers[$key] ?? throw new ProblemException(422, 'unknown-provider', 'Unknown calendar', 'You can connect an Outlook or Google calendar.');
    }

    /** @return array<string, bool> */
    public function available(): array
    {
        return array_map(fn (CalendarProvider $p): bool => $p->configured(), $this->providers);
    }
}
