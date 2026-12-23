<?php

declare(strict_types=1);

namespace App\Modules\Property\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Property\Models\LeaseDue;
use App\Modules\Property\Services\Leases;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

/** Sends one workspace's lease reminders due today, inside its own context (Sprint 28A). */
final class SendLeaseReminders implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Leases $leases, Organisations $organisations): void
    {
        $today = Carbon::now(Leases::TZ)->toDateString();
        $due = LeaseDue::query()->where('group_id', $this->groupId)->where('remind_on', '<=', $today)->pluck('lease_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn (): int => $leases->remindDue(array_values($due)));
    }
}
