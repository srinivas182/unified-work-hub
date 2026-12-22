<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Jobs\SendPaymentReminders;
use App\Modules\Billing\Models\ReminderDue;
use Illuminate\Console\Command;

/** Runs by itself every 15 minutes: wakes workspaces with payment reminders due. */
final class SendPaymentRemindersCommand extends Command
{
    protected $signature = 'billing:reminders';

    protected $description = 'Send polite payment reminders for invoices on the days each company chose';

    public function handle(): int
    {
        $groups = ReminderDue::query()->where('remind_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            SendPaymentReminders::dispatch((string) $groupId);
        }
        $this->info('Queued payment reminders for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
