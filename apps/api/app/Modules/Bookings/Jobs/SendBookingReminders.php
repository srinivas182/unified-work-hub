<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Jobs;

use App\Modules\Bookings\Models\Due;
use App\Modules\Bookings\Services\Bookings;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

/** One workspace's booking reminders that are due (Sprint 43A). */
final class SendBookingReminders implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Bookings $bookings, Organisations $organisations): void
    {
        $due = Due::query()->where('group_id', $this->groupId)->where('remind_at', '<=', Carbon::now())->pluck('item_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $bookings): void {
            foreach ($due as $id) {
                $bookings->remind($id);
            }
        });
    }
}
