<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Jobs;

use App\Modules\Workflows\Models\Wakeup;
use App\Modules\Workflows\Services\Runner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs in one workspace whose timers are due. */
final class WakeRuns implements ShouldBeUnique, ShouldQueue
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

    public function handle(Runner $runner): void
    {
        foreach (Wakeup::query()->where('group_id', $this->groupId)->where('wake_at', '<=', now())->pluck('run_id') as $runId) {
            Wakeup::query()->whereKey($runId)->delete();
            $runner->resume($this->groupId, 'timer', null, 'fired', (string) $runId);
        }
    }
}
