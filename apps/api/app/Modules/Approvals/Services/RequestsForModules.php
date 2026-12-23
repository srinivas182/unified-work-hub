<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;

final readonly class RequestsForModules implements ApprovalRequests
{
    public function __construct(private Approvals $approvals) {}

    public function askFor(string $companyId, string $subjectType, string $title, ?int $amount, ?string $details, ?string $jobId, string $requestedBy, string $sourceModule, string $sourceId, ?array $approverIds = null): string
    {
        return $this->approvals->askFor([
            'company_id' => $companyId, 'subject_type' => $subjectType, 'title' => $title, 'amount' => $amount, 'details' => $details, 'job_id' => $jobId,
        ], $requestedBy, $sourceModule, $sourceId, $approverIds)->id;
    }

    public function withdraw(string $requestId): void
    {
        $this->approvals->withdraw($requestId);
    }
}
