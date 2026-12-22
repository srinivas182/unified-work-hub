<?php

declare(strict_types=1);

namespace App\Modules\Work\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Models\RecurringDue;
use App\Modules\Work\Services\RecurringWork;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Makes one workspace's recurring jobs that are due, inside its own context. */
final class RunRecurringJobs implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, RecurringWork $work, Organisations $organisations): void
    {
        $due = RecurringDue::query()->where('group_id', $this->groupId)->where('run_at', '<=', now())->pluck('recurring_job_id')->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $work): void {
            $work->runDue(array_values(array_map('strval', $due)));
            // Rows whose recurring job is gone (deleted) are cleared.
            RecurringDue::query()->whereIn('recurring_job_id', $due)->where('run_at', '<=', now())->delete();
        });
    }
}
