<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Console;

use App\Modules\Accounting\Jobs\SyncBankFeeds;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Run by the scheduler; nobody needs to run it by hand. */
final class SyncBankFeedsCommand extends Command
{
    protected $signature = 'accounting:sync-bank-feeds';

    protected $description = 'Fetch new bank transactions for feeds that are due';

    public function handle(): int
    {
        $groups = DB::table('acc_bank_feed_runs')->where('next_run_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            SyncBankFeeds::dispatch((string) $groupId);
        }
        $this->info('Queued bank feeds for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
