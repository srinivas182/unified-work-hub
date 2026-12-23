<?php

declare(strict_types=1);

namespace App\Modules\Devices\Jobs;

use App\Modules\Devices\Models\Device;
use App\Modules\Devices\Models\Due;
use App\Modules\Devices\Notifications\WarrantyEnding;
use App\Modules\Devices\Services\ClientIt;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One workspace's warranty reminders and maintenance visits due today (Sprint 28C). */
final class RunDevicesDue implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, ClientIt $it, People $people, Organisations $organisations): void
    {
        $due = Due::query()->where('group_id', $this->groupId)->where('remind_on', '<=', ClientIt::today()->toDateString())->pluck('item_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn (): int => $it->runDue(array_values($due), function (Device $d, int $days, string $client) use ($people): void {
            $to = array_values(array_unique([...$people->withRole('company_owner', $d->company_id), ...$people->withRole('company_admin', $d->company_id), ...$people->withRole('supervisor', $d->company_id)]));
            $people->notify($to, new WarrantyEnding($d->name, $client, $d->warranty_ends_on?->format('D j M Y') ?? '', $days));
        }));
    }
}
