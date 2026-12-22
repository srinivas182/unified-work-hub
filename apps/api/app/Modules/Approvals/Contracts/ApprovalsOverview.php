<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Contracts;

/** Approval figures for dashboards and the morning summary (signed-in person's view). */
interface ApprovalsOverview
{
    /**
     * What's waiting for the signed-in person, newest first.
     *
     * @return array{count: int, items: list<array{id: string, title: string, amount_text: string, requested_by: string|null, since: string}>}
     */
    public function waitingForMe(int $limit = 5): array;

    /**
     * Pending requests in these companies (that the person can see) and how long the oldest has waited.
     *
     * @param  list<string>  $companyIds
     * @return array{pending: int, oldest_since: string|null, by_company: array<string, int>}
     */
    public function pending(array $companyIds): array;
}
