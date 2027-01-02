<?php

declare(strict_types=1);

namespace App\Modules\Staff\Console;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Staff\Jobs\ProcessLeavers;
use Illuminate\Console\Command;

final class ProcessLeaversCommand extends Command
{
    protected $signature = 'staff:leavers';

    protected $description = 'End access and stop pay for people whose last day is over';

    public function handle(Organisations $organisations): int
    {
        $groups = $organisations->groupIdsOnThisServer();
        foreach ($groups as $groupId) {
            ProcessLeavers::dispatch($groupId);
        }
        $this->info('Checked leavers in '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
