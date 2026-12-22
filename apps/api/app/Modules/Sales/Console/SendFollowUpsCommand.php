<?php

declare(strict_types=1);

namespace App\Modules\Sales\Console;

use App\Modules\Sales\Jobs\SendFollowUps;
use App\Modules\Sales\Models\ReminderDue;
use Illuminate\Console\Command;

/** Runs by itself every 15 minutes: wakes workspaces with deal follow-ups due. */
final class SendFollowUpsCommand extends Command
{
    protected $signature = 'sales:follow-ups';

    protected $description = 'Remind deal owners when a deal has waited too long in its stage';

    public function handle(): int
    {
        $groups = ReminderDue::query()->where('remind_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            SendFollowUps::dispatch((string) $groupId);
        }
        $this->info('Queued follow-ups for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
