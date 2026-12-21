<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Jobs;

use App\Modules\Calendar\Models\CalendarConnection;
use App\Modules\Calendar\Services\CalendarSync;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One sync run for one person's calendar; one at a time per connection. */
final class SyncCalendar implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 240;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $groupId, public readonly string $userId, public readonly string $connectionId) {}

    public function uniqueId(): string
    {
        return $this->connectionId;
    }

    public function handle(TenantContextManager $tenancy, CalendarSync $sync, Organisations $organisations): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies, $this->userId), function () use ($sync): void {
            $connection = CalendarConnection::query()->find($this->connectionId);
            if ($connection !== null && $connection->status === 'active') {
                $sync->sync($connection);
            }
        });
    }
}
