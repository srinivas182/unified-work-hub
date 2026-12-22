<?php

declare(strict_types=1);

namespace App\Modules\Routing\Console;

use App\Modules\Routing\Jobs\ChaseTriage;
use App\Modules\Routing\Models\Check;
use Illuminate\Console\Command;

final class ChaseTriageCommand extends Command
{
    protected $signature = 'routing:chase';

    protected $description = 'Escalate requests that waited too long to be sorted';

    public function handle(): int
    {
        $groups = Check::query()->where('check_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            ChaseTriage::dispatch((string) $groupId);
        }
        $this->info('Queued triage checks for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
