<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Jobs\SendMonthlyStatements;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Run by the scheduler each morning; nobody needs to run it by hand. */
final class SendMonthlyStatementsCommand extends Command
{
    protected $signature = 'billing:send-statements';

    protected $description = 'Send monthly client statements for companies whose day it is';

    public function handle(): int
    {
        $groups = DB::table('billing_statement_due')->where('next_run_on', '<=', Carbon::today()->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            SendMonthlyStatements::dispatch((string) $groupId);
        }
        $this->info('Queued statements for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
