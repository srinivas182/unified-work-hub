<?php

declare(strict_types=1);

namespace App\Modules\Assets\Jobs;

use App\Modules\Assets\Models\Due;
use App\Modules\Assets\Services\Fleet;
use App\Modules\Assets\Services\Maintenance;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One workspace's maintenance jobs and vehicle papers due this morning (Sprints 41A and 41B). */
final class RunAssetsDue implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Maintenance $maintenance, Fleet $fleet, Organisations $organisations): void
    {
        $due = Due::query()->where('group_id', $this->groupId)->where('remind_on', '<=', Maintenance::today()->toDateString())->pluck('item_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn (): int => $maintenance->runDue(array_values($due)) + $fleet->runPapers(array_values($due)));
    }
}
