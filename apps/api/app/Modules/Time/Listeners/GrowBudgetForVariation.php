<?php

declare(strict_types=1);

namespace App\Modules\Time\Listeners;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Site\Events\VariationApproved;
use App\Modules\Time\Models\JobBudget;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/** An approved variation adds its price to the job's money budget, if it has one (Sprint 27B). */
final readonly class GrowBudgetForVariation
{
    public function __construct(private TenantContextManager $tenancy, private Organisations $organisations) {}

    public function handle(VariationApproved $e): void
    {
        $companies = $this->tenancy->run(new TenantContext($e->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($e->groupId, $companies), function () use ($e): void {
            $b = JobBudget::query()->where('job_id', $e->jobId)->whereNotNull('budget_minor')->first();
            if ($b !== null) {
                $b->forceFill(['budget_minor' => (int) $b->budget_minor + $e->amountMinor])->save();
            }
        });
    }
}
