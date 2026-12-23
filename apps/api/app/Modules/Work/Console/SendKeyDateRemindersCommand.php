<?php

declare(strict_types=1);

namespace App\Modules\Work\Console;

use App\Modules\Work\Jobs\SendKeyDateReminders;
use App\Modules\Work\Models\KeyDateDue;
use App\Modules\Work\Services\KeyDates;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

final class SendKeyDateRemindersCommand extends Command
{
    protected $signature = 'work:key-dates';

    protected $description = 'Send reminders for key dates coming up';

    public function handle(): int
    {
        $groups = KeyDateDue::query()->where('remind_on', '<=', Carbon::now(KeyDates::TZ)->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            SendKeyDateReminders::dispatch((string) $groupId);
        }
        $this->info('Queued key-date reminders for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
