<?php

declare(strict_types=1);

namespace App\Modules\Targets\Services;

use App\Modules\Organisation\Contracts\Organisations;

final readonly class TargetLinks
{
    public function __construct(private Organisations $organisations) {}

    public function job(string $companyId, string $jobId): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/jobs/'.$jobId;
    }
}
