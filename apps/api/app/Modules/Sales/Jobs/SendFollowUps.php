<?php

declare(strict_types=1);

namespace App\Modules\Sales\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Sales\Models\ReminderDue;
use App\Modules\Sales\Services\FollowUps;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one workspace's due deal follow-ups (Sprint 21C). */
final class SendFollowUps implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, FollowUps $followUps, Organisations $organisations): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn (): int => $followUps->run());
        ReminderDue::query()->where('group_id', $this->groupId)->where('remind_at', '<=', now())->delete();
    }
}
