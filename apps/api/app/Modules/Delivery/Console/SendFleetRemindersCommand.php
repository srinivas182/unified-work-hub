<?php

declare(strict_types=1);

namespace App\Modules\Delivery\Console;

use App\Modules\Delivery\Jobs\SendFleetReminders;
use App\Modules\Delivery\Models\FleetDue;
use App\Modules\Delivery\Services\Fleet;
use Illuminate\Console\Command;

final class SendFleetRemindersCommand extends Command
{
    protected $signature = 'delivery:fleet-reminders';

    protected $description = 'Send licence disc, service, roadworthy, licence and PrDP reminders due today';

    public function handle(): int
    {
        $groups = FleetDue::query()->where('remind_on', '<=', Fleet::today()->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            SendFleetReminders::dispatch((string) $groupId);
        }
        $this->info('Queued fleet reminders for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
