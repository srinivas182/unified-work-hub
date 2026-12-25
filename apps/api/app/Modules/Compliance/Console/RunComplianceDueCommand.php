<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Console;

use App\Modules\Compliance\Jobs\RunComplianceDue;
use App\Modules\Compliance\Models\Due;
use App\Modules\Compliance\Services\Checks;
use Illuminate\Console\Command;

/** Runs on its own each morning (scheduled in the module's provider); nobody types it. */
final class RunComplianceDueCommand extends Command
{
    protected $signature = 'compliance:due';

    protected $description = 'Missed checks and certificates about to expire';

    public function handle(): int
    {
        $groups = Due::query()->where('remind_on', '<=', Checks::today()->toDateString())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            RunComplianceDue::dispatch((string) $groupId);
        }
        $this->info('Queued compliance for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
