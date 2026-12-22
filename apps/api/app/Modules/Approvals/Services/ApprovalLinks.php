<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Organisation\Contracts\Organisations;

final readonly class ApprovalLinks
{
    public function __construct(private Organisations $organisations) {}

    public function request(string $companyId, string $requestId): string
    {
        return $this->base($companyId).'/approvals/'.$requestId;
    }

    public function quick(string $companyId, string $token): string
    {
        return $this->base($companyId).'/approve/'.$token;
    }

    private function base(string $companyId): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '');
    }
}
