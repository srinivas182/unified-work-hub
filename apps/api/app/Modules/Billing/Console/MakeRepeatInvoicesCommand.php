<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Jobs\MakeRepeatInvoices;
use App\Modules\Billing\Models\RecurringDue;
use App\Support\Dates\SaDate;
use Illuminate\Console\Command;

/** Run by the scheduler each morning (South African time); nobody needs to run it by hand. Safe to run twice. */
final class MakeRepeatInvoicesCommand extends Command
{
    protected $signature = 'billing:repeat-invoices';

    protected $description = 'Make the repeating invoices that are due today';

    public function handle(): int
    {
        $groups = RecurringDue::query()->whereDate('next_on', '<=', SaDate::todayString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            MakeRepeatInvoices::dispatch((string) $groupId);
        }
        $this->info('Queued repeating invoices for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
