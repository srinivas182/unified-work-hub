<?php

declare(strict_types=1);

namespace App\Modules\Setup\Console;

use App\Modules\Setup\Jobs\SendGettingStartedTip;
use App\Modules\Setup\Models\NudgeDue;
use App\Modules\Setup\Services\GettingStarted;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

final class SendGettingStartedTipsCommand extends Command
{
    protected $signature = 'setup:getting-started-tips';

    protected $description = 'Send new workspaces their getting-started tip for today';

    public function handle(): int
    {
        $groups = NudgeDue::query()->where('remind_on', '<=', Carbon::now(GettingStarted::TZ)->toDateString())->pluck('group_id');
        foreach ($groups as $groupId) {
            SendGettingStartedTip::dispatch((string) $groupId);
        }
        $this->info('Queued getting-started tips for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
