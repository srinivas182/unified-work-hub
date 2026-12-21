<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Organisation\Contracts\Organisations;

/** Links into the web app, on the company's own address when it has one. */
final readonly class JobLinks
{
    public function __construct(private Organisations $organisations) {}

    public function job(string $companyId, string $jobId): string
    {
        $host = $this->organisations->companyHost($companyId);
        if ($host === null) {
            $host = $this->organisations->currentGroup()->primaryHost ?? '';
        }
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');

        return $scheme.'://'.$host.(is_numeric($port) ? ':'.$port : '').'/jobs/'.$jobId;
    }
}
