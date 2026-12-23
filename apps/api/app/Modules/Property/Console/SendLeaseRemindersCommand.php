<?php

declare(strict_types=1);

namespace App\Modules\Property\Console;

use App\Modules\Property\Jobs\SendLeaseReminders;
use App\Modules\Property\Models\LeaseDue;
use App\Modules\Property\Services\Leases;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

final class SendLeaseRemindersCommand extends Command
{
    protected $signature = 'property:lease-reminders';

    protected $description = 'Send lease reminders (renewal, escalation, move-out) due today';

    public function handle(): int
    {
        $groups = LeaseDue::query()->where('remind_on', '<=', Carbon::now(Leases::TZ)->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            SendLeaseReminders::dispatch((string) $groupId);
        }
        $this->info('Queued lease reminders for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
