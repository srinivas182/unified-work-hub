<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Jobs;

use App\Modules\Calendar\Models\CalendarEvent;
use App\Modules\Calendar\Services\CalendarSync;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Updates each person's connected calendar for one entry (as that person: only their connection is visible). */
final class PushToCalendars implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /** @param list<string> $userIds */
    public function __construct(public readonly string $groupId, public readonly string $eventId, public readonly array $userIds) {}

    public function handle(TenantContextManager $tenancy, CalendarSync $sync, Organisations $organisations): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        foreach (array_values(array_unique($this->userIds)) as $userId) {
            $tenancy->run(new TenantContext($this->groupId, $companies, $userId), function () use ($sync, $userId): void {
                $connection = $sync->connection($userId);
                $event = CalendarEvent::query()->find($this->eventId);
                if ($connection !== null && $event !== null) {
                    $sync->pushEvent($connection, $event);
                }
            });
        }
    }
}
