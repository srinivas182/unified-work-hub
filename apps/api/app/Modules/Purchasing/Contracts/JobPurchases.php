<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Contracts;

/** What was bought for jobs, for costing (Sprint 24C). Amounts exclude VAT when the company is VAT registered. */
interface JobPurchases
{
    /**
     * Per job: `spent_minor` (confirmed supplier invoices on the job's orders) and
     * `committed_minor` (sent orders not yet invoiced).
     *
     * @param  list<string>  $jobIds
     * @return array<string, array{spent_minor: int, committed_minor: int}>
     */
    public function forJobs(array $jobIds): array;

    /** The job a purchase order is for, if any. */
    public function jobOfOrder(string $orderId): ?string;
}
