<?php

declare(strict_types=1);

namespace App\Modules\Credits\Console;

use App\Modules\Credits\Jobs\SendStatement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SendStatementsCommand extends Command
{
    protected $signature = 'credits:statements';

    protected $description = 'Email last month’s WhatsApp credit statement to each workspace';

    public function handle(): int
    {
        $groups = DB::table('credits_groups')->pluck('group_id');
        foreach ($groups as $group) {
            SendStatement::dispatch((string) $group);
        }
        $this->info('Queued statements for '.count($groups).' workspaces.');

        return self::SUCCESS;
    }
}
