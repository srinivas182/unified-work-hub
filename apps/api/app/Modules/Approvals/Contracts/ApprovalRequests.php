<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Contracts;

/** Asking for approval from another module (e.g. a workflow step). The answer arrives as ApprovalDecided. */
interface ApprovalRequests
{
    /**
     * Uses the group's approval rules like any request. `requestedBy` is the person the request
     * is made for (they can't approve it themselves); `sourceModule`/`sourceId` come back in ApprovalDecided.
     * `approverIds` (Sprint 26B, e.g. the person's manager) answer first when the company has no rule of its own
     * for this kind of request; if they don't answer it goes to HR and the owner.
     *
     * @param  list<string>|null  $approverIds
     */
    public function askFor(string $companyId, string $subjectType, string $title, ?int $amount, ?string $details, ?string $jobId, string $requestedBy, string $sourceModule, string $sourceId, ?array $approverIds = null): string;

    /**
     * Whether the company or group set a rule for exactly this kind of request that this amount
     * reaches (Sprint R3), e.g. "supplier payments from R50 000 need the owner". Rules for "any type"
     * don't count, so a general rule doesn't stop everyday payments.
     */
    public function hasRuleFor(string $companyId, string $subjectType, int $amount): bool;

    /** The asking module withdrew its request (Sprint 26B), e.g. the person cancelled their leave. Does nothing once decided. */
    public function withdraw(string $requestId): void;

    /** Whether the person is (or was) asked to decide this request (Sprint 43C), so the asking module can show them what it's about. */
    public function isApprover(string $requestId, string $userId): bool;

    /** The last comment a decider left (Sprint 43C), e.g. why an expense was turned down. */
    public function lastComment(string $requestId): ?string;
}
