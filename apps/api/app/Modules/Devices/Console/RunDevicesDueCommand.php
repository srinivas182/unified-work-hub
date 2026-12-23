<?php

declare(strict_types=1);

namespace App\Modules\Devices\Console;

use App\Modules\Devices\Jobs\RunDevicesDue;
use App\Modules\Devices\Models\Due;
use App\Modules\Devices\Services\ClientIt;
use Illuminate\Console\Command;

final class RunDevicesDueCommand extends Command
{
    protected $signature = 'devices:due';

    protected $description = 'Send warranty reminders and create maintenance visits due today';

    public function handle(): int
    {
        $groups = Due::query()->where('remind_on', '<=', ClientIt::today()->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            RunDevicesDue::dispatch((string) $groupId);
        }
        $this->info('Queued device work for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
