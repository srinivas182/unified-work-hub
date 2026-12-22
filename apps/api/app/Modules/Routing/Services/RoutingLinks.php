<?php

declare(strict_types=1);

namespace App\Modules\Routing\Services;

use App\Modules\Organisation\Contracts\Organisations;

/** Links into the web app on the group's main address. */
final readonly class RoutingLinks
{
    public function __construct(private Organisations $organisations) {}

    public function triage(): string
    {
        return $this->to('/triage');
    }

    public function routing(): string
    {
        return $this->to('/settings/routing');
    }

    private function to(string $path): string
    {
        $host = $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }
}
