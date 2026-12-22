<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Console;

use App\Modules\Approvals\Jobs\ChaseApprovals;
use App\Modules\Approvals\Models\Check;
use Illuminate\Console\Command;

final class ChaseApprovalsCommand extends Command
{
    protected $signature = 'approvals:chase';

    protected $description = 'Send approval reminders and escalations that are due';

    public function handle(): int
    {
        $groups = Check::query()->where('check_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            ChaseApprovals::dispatch((string) $groupId);
        }
        $this->info('Queued approval checks for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
