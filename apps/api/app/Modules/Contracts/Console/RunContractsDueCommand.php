<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Console;

use App\Modules\Contracts\Jobs\RunContractsDue;
use App\Modules\Contracts\Models\Due;
use App\Modules\Contracts\Services\Contracts;
use Illuminate\Console\Command;

/** Runs on its own each morning (scheduled in the module's provider); nobody types it. */
final class RunContractsDueCommand extends Command
{
    protected $signature = 'contracts:due';

    protected $description = 'Renewal alerts, contracts renewing on their own, and contracts ending';

    public function handle(): int
    {
        $groups = Due::query()->where('remind_on', '<=', Contracts::today()->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            RunContractsDue::dispatch((string) $groupId);
        }
        $this->info('Queued contracts for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
