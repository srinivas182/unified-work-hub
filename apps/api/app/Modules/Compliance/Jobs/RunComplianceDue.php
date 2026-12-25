<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Jobs;

use App\Modules\Compliance\Models\Due;
use App\Modules\Compliance\Services\Checks;
use App\Modules\Compliance\Services\Popia;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One workspace's checks and certificates to look at this morning (Sprint 44A). */
final class RunComplianceDue implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Checks $checks, Popia $popia, Organisations $organisations): void
    {
        $due = Due::query()->where('group_id', $this->groupId)->where('remind_on', '<=', Checks::today()->toDateString())->pluck('item_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn (): int => $checks->runDue(array_values($due)) + $popia->runDue(array_values($due)));
    }
}
