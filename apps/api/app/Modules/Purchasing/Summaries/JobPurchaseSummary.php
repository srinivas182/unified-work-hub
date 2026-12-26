<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Summaries;

use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Permissions;
use App\Modules\Purchasing\Services\JobPurchaseTotals;
use App\Modules\Purchasing\Services\PurchasingAccess;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** What was bought for a job, for people who can see purchases (Sprint 53E, ADR-0146). */
final readonly class JobPurchaseSummary implements RecordSummary
{
    public function __construct(private JobPurchaseTotals $totals, private PurchasingAccess $access) {}

    public function subject(): string
    {
        return 'job';
    }

    public function owns(): bool
    {
        return false;
    }

    public function figures(string $id): ?array
    {
        $company = PurchaseOrder::query()->where('job_id', $id)->value('company_id');
        if (! is_string($company) || ! $this->access->can(Permissions::VIEW, $company)) {
            return null;
        }
        $t = $this->totals->forJobs([$id])[$id] ?? ['spent_minor' => 0, 'committed_minor' => 0];

        return [
            Insight::kpi('bought', 'Bought for this job', $t['spent_minor'], 'rands', hint: 'Excluding VAT'),
            Insight::kpi('on_order', 'Still on order', $t['committed_minor'], 'rands'),
        ];
    }
}
