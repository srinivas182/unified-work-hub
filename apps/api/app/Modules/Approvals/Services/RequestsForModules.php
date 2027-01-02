<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Models\Decision;

final readonly class RequestsForModules implements ApprovalRequests
{
    public function __construct(private Approvals $approvals, private ApprovalRules $rules) {}

    public function askFor(string $companyId, string $subjectType, string $title, ?int $amount, ?string $details, ?string $jobId, string $requestedBy, string $sourceModule, string $sourceId, ?array $approverIds = null): string
    {
        return $this->approvals->askFor([
            'company_id' => $companyId, 'subject_type' => $subjectType, 'title' => $title, 'amount' => $amount, 'details' => $details, 'job_id' => $jobId,
        ], $requestedBy, $sourceModule, $sourceId, $approverIds)->id;
    }

    public function hasRuleFor(string $companyId, string $subjectType, int $amount): bool
    {
        return $this->rules->matchExactly($companyId, $subjectType, $amount) !== null;
    }

    public function withdraw(string $requestId): void
    {
        $this->approvals->withdraw($requestId);
    }

    public function isApprover(string $requestId, string $userId): bool
    {
        return Decision::query()->where('request_id', $requestId)->where('approver_id', $userId)->exists();
    }

    public function lastComment(string $requestId): ?string
    {
        $comment = Decision::query()->where('request_id', $requestId)->whereNotNull('comment')->whereNotNull('decided_at')->orderByDesc('decided_at')->value('comment');

        return is_string($comment) && trim($comment) !== '' ? $comment : null;
    }
}
