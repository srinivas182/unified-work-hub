<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Console;

use App\Modules\Accounting\Jobs\RunAccountingSyncs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Run by the scheduler; nobody needs to run it by hand. */
final class RunAccountingSyncsCommand extends Command
{
    protected $signature = 'accounting:run-syncs';

    protected $description = 'Sync invoices and payments with Xero, Sage or QuickBooks for companies that are due';

    public function handle(): int
    {
        $groups = DB::table('acc_sync_runs')->where('next_run_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            RunAccountingSyncs::dispatch((string) $groupId);
        }
        $this->info('Queued accounting syncs for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
