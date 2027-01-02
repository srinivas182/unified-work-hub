<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Contracts;

/** "While I'm away, send my approvals to…" for other modules (Batch C, ADR-0171), e.g. Leave suggesting it. */
interface ApprovalCover
{
    /**
     * Whether to suggest that someone sets approval cover for these dates: they decide approvals
     * (they were asked lately, are named in a rule, or own the company or group) and no cover
     * covers the whole time yet.
     */
    public function shouldSuggest(string $userId, string $companyId, string $from, string $to): bool;
}
