<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\CalendarProviders\CalendarProviders;
use App\Modules\Integrations\Contracts\IntegrationSource;

/** Your own calendar link, shown on the Integrations page (ADR-0043). */
final readonly class CalendarIntegrationSource implements IntegrationSource
{
    public function __construct(private CalendarConnections $connections, private CalendarProviders $providers) {}

    public function connections(): array
    {
        $mine = $this->connections->mine();
        if ($mine === null) {
            return [];
        }

        return [[
            'provider' => $mine->provider.'_calendar',
            'id' => $mine->id,
            'company_id' => null,
            'label' => $mine->address,
            'status' => $mine->status === 'active' && $mine->last_error === null ? 'connected' : 'needs_attention',
            'detail' => $mine->last_error,
        ]];
    }

    public function availability(): array
    {
        $out = [];
        foreach ($this->providers->available() as $key => $available) {
            $out[$key.'_calendar'] = $available;
        }

        return $out;
    }
}
