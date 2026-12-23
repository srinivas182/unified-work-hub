<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Jobs;

use App\Modules\Delivery\Models\FleetDue;
use App\Modules\Delivery\Services\Fleet;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one workspace's fleet reminders due today, inside its own context (Sprint 28B-2). */
final class SendFleetReminders implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Fleet $fleet, Organisations $organisations): void
    {
        $due = FleetDue::query()->where('group_id', $this->groupId)->where('remind_on', '<=', Fleet::today()->toDateString())->pluck('item_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn (): int => $fleet->remindDue(array_values($due)));
    }
}
