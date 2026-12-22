<?php

declare(strict_types=1);

namespace App\Modules\Work\Console;

use App\Modules\Work\Jobs\RunRecurringJobs;
use App\Modules\Work\Models\RecurringDue;
use Illuminate\Console\Command;

final class RunRecurringJobsCommand extends Command
{
    protected $signature = 'work:recurring';

    protected $description = 'Make recurring jobs that are due';

    public function handle(): int
    {
        $groups = RecurringDue::query()->where('run_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            RunRecurringJobs::dispatch((string) $groupId);
        }
        $this->info('Queued recurring jobs for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
