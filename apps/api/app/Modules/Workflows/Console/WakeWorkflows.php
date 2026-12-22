<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Console;

use App\Modules\Workflows\Jobs\WakeRuns;
use App\Modules\Workflows\Models\Wakeup;
use Illuminate\Console\Command;

final class WakeWorkflows extends Command
{
    protected $signature = 'workflows:wake';

    protected $description = 'Move on workflow runs whose waiting time is over';

    public function handle(): int
    {
        $groups = Wakeup::query()->where('wake_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            WakeRuns::dispatch((string) $groupId);
        }
        $this->info('Queued workflow wake-ups for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
