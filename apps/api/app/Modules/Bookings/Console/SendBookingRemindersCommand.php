<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Console;

use App\Modules\Bookings\Jobs\SendBookingReminders;
use App\Modules\Bookings\Models\Due;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Runs on its own every hour (scheduled in the module's provider); nobody types it. */
final class SendBookingRemindersCommand extends Command
{
    protected $signature = 'bookings:remind';

    protected $description = 'Send the reminders for tomorrow’s bookings';

    public function handle(): int
    {
        $groups = Due::query()->where('remind_at', '<=', Carbon::now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            SendBookingReminders::dispatch((string) $groupId);
        }
        $this->info('Queued booking reminders for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
