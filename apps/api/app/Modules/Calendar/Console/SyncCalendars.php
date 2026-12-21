<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Console;

use App\Modules\Calendar\Jobs\SyncCalendar;
use App\Modules\Calendar\Models\SyncRoute;
use Illuminate\Console\Command;

final class SyncCalendars extends Command
{
    protected $signature = 'calendar:sync';

    protected $description = 'Sync connected Outlook and Google calendars both ways';

    public function handle(): int
    {
        $count = 0;
        SyncRoute::query()->orderBy('connection_id')->each(function (SyncRoute $route) use (&$count): void {
            SyncCalendar::dispatch($route->group_id, $route->user_id, $route->connection_id);
            $count++;
        });
        $this->info("Queued {$count} calendar syncs.");

        return self::SUCCESS;
    }
}
