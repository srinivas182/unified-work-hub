<?php

declare(strict_types=1);

namespace App\Modules\Targets\Console;

use App\Modules\Targets\Jobs\CheckTimeTargets;
use App\Modules\Targets\Models\Check;
use Illuminate\Console\Command;

final class CheckTargets extends Command
{
    protected $signature = 'targets:check';

    protected $description = 'Send time target reminders, warnings and escalations that are due';

    public function handle(): int
    {
        $groups = Check::query()->where('check_at', '<=', now())->distinct()->pluck('group_id');
        foreach ($groups as $groupId) {
            CheckTimeTargets::dispatch((string) $groupId);
        }
        $this->info('Queued checks for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
