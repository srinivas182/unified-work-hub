<?php

declare(strict_types=1);

namespace App\Modules\Work\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Models\KeyDateDue;
use App\Modules\Work\Services\KeyDates;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

/** Sends one workspace's key-date reminders due today, inside its own context (Sprint 27A). */
final class SendKeyDateReminders implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, KeyDates $dates, Organisations $organisations): void
    {
        $today = Carbon::now(KeyDates::TZ)->toDateString();
        $due = KeyDateDue::query()->where('group_id', $this->groupId)->where('remind_on', '<=', $today)->pluck('key_date_id')->map(fn ($id): string => (string) $id)->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $dates, $today): void {
            $dates->remindDue(array_values($due));
            // Rows for dates that are gone or past their reminders are cleared.
            KeyDateDue::query()->whereIn('key_date_id', $due)->where('remind_on', '<', $today)->delete();
        });
    }
}
