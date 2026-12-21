<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\Models\CalendarEvent;
use App\Modules\Organisation\Contracts\Organisations;

/** Links into the web app's calendar. */
final readonly class CalendarLinks
{
    public function __construct(private Organisations $organisations) {}

    public function event(CalendarEvent $event): string
    {
        return $this->base($event->company_id).'/calendar?event='.$event->id;
    }

    /** @param array<string, string> $query */
    public function settings(array $query = []): string
    {
        return $this->base(null).'/settings/calendar'.($query === [] ? '' : '?'.http_build_query($query));
    }

    private function base(?string $companyId): string
    {
        $host = $companyId !== null ? $this->organisations->companyHost($companyId) : null;
        $host ??= $this->organisations->currentGroup()->primaryHost ?? '';
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');

        return $scheme.'://'.$host.(is_numeric($port) ? ':'.$port : '');
    }
}
