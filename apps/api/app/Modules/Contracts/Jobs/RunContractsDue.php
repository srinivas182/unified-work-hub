<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Jobs;

use App\Modules\Contracts\Models\Due;
use App\Modules\Contracts\Services\Contracts;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One workspace's contracts to look at this morning (Sprint 43B). */
final class RunContractsDue implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Contracts $contracts, Organisations $organisations): void
    {
        $due = Due::query()->where('group_id', $this->groupId)->where('remind_on', '<=', Contracts::today()->toDateString())->pluck('item_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn (): int => $contracts->runDue(array_values($due)));
    }
}
