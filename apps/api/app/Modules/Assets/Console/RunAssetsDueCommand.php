<?php

declare(strict_types=1);

namespace App\Modules\Assets\Console;

use App\Modules\Assets\Jobs\RunAssetsDue;
use App\Modules\Assets\Models\Due;
use App\Modules\Assets\Services\Maintenance;
use Illuminate\Console\Command;

/** Runs on its own each morning (scheduled in the module's provider); nobody types it. */
final class RunAssetsDueCommand extends Command
{
    protected $signature = 'assets:due';

    protected $description = 'Make maintenance jobs that are due today';

    public function handle(): int
    {
        $groups = Due::query()->where('remind_on', '<=', Maintenance::today()->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            RunAssetsDue::dispatch((string) $groupId);
        }
        $this->info('Queued maintenance for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
