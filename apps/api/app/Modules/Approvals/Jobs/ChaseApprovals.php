<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Jobs;

use App\Modules\Approvals\Models\Check;
use App\Modules\Approvals\Models\Decision;
use App\Modules\Approvals\Services\Approvals;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Reminders and escalations that are due in one workspace. */
final class ChaseApprovals implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Approvals $approvals, Organisations $organisations): void
    {
        $due = Check::query()->where('group_id', $this->groupId)->where('check_at', '<=', now())->pluck('decision_id')->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $approvals): void {
            $found = Decision::query()->whereIn('id', $due)->get();
            foreach ($found as $decision) {
                $approvals->chase($decision);
            }
            Check::query()->whereIn('decision_id', array_diff($due, $found->pluck('id')->all()))->delete();
        });
    }
}
