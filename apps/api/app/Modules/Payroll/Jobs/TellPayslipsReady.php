<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Payroll\Services\PayRuns;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * "Your payslip is ready" for one finalised run (Batch C, ADR-0171). Sent a
 * few minutes after locking, so a mistake can be undone first; does nothing
 * if the run was undone (or undone and locked again) in the meantime.
 */
final class TellPayslipsReady implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $groupId, public readonly string $runId, public readonly string $postingRef) {}

    public function handle(TenantContextManager $tenancy, Organisations $organisations, PayRuns $runs): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn () => $runs->tellPayslipsReady($this->runId, $this->postingRef));
    }
}
