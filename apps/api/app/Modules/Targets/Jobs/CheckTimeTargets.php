<?php

declare(strict_types=1);

namespace App\Modules\Targets\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Targets\Models\Check;
use App\Modules\Targets\Models\Clock;
use App\Modules\Targets\Services\Clocks;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Looks at one workspace's clocks that are due (one run at a time per workspace). */
final class CheckTimeTargets implements ShouldBeUnique, ShouldQueue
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

    public function handle(TenantContextManager $tenancy, Clocks $clocks, Organisations $organisations): void
    {
        $due = Check::query()->where('group_id', $this->groupId)->where('check_at', '<=', now())->pluck('clock_id')->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $clocks): void {
            foreach (Clock::query()->whereIn('id', $due)->get() as $clock) {
                $clocks->check($clock);
            }
            // Clocks that no longer exist (job deleted).
            Check::query()->whereIn('clock_id', $due)->whereNotIn('clock_id', Clock::query()->whereIn('id', $due)->pluck('id'))->delete();
        });
    }
}
