<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Contracts;

/** Asking for approval from another module (e.g. a workflow step). The answer arrives as ApprovalDecided. */
interface ApprovalRequests
{
    /**
     * Uses the group's approval rules like any request. `requestedBy` is the person the request
     * is made for (they can't approve it themselves); `sourceModule`/`sourceId` come back in ApprovalDecided.
     */
    public function askFor(string $companyId, string $subjectType, string $title, ?int $amount, ?string $details, ?string $jobId, string $requestedBy, string $sourceModule, string $sourceId): string;
}
